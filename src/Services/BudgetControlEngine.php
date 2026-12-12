<?php

namespace Nml\FinCore\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Nml\FinCore\Enums\JvStatus;
use Nml\FinCore\Exceptions\AccountingException;
use Nml\FinCore\Models\Budget;
use Nml\FinCore\Models\BudgetCommitment;

class BudgetControlEngine
{
    /**
     * Check budget availability against Budget - Actuals - Active Commitments,
     * enforcing WARN, ALLOW_WITH_JUSTIFICATION, or HARD_BLOCK policies.
     */
    public function checkBudgetAvailability(
        int $accountId,
        int $year,
        int $month,
        float $proposedAmount,
        ?string $sbuCode = null,
        ?string $justification = null,
        ?string $policyOverride = null
    ): array {
        $budgetQuery = Budget::where('account_id', $accountId)
            ->where('fiscal_year', $year)
            ->where('month', $month);
        if ($sbuCode !== null) {
            $budgetQuery->where('sbu_code', $sbuCode);
        }

        $budgetAmount = round((float) $budgetQuery->sum('amount'), 2);
        $actualAmount = $this->getActualExpense($accountId, $year, $month, $sbuCode);

        $commitQuery = BudgetCommitment::where('account_id', $accountId)
            ->where('year', $year)
            ->where('month', $month)
            ->where('status', 'committed');
        if ($sbuCode !== null) {
            $commitQuery->where('sbu_code', $sbuCode);
        }
        $committedAmount = round((float) $commitQuery->sum('amount'), 2);

        $available = round($budgetAmount - $actualAmount - $committedAmount, 2);
        $proposed = round($proposedAmount, 2);
        $wouldExceed = $budgetAmount > 0 && $proposed > $available;
        $overrun = $wouldExceed ? round($proposed - $available, 2) : 0.0;

        $policy = strtoupper($policyOverride ?? (string) config('accounting.budget_control.policy', 'WARN'));
        $warning = null;

        if ($wouldExceed) {
            if ($policy === 'HARD_BLOCK') {
                throw new AccountingException(
                    "Budget HARD_BLOCK: Account #{$accountId} ({$year}-{$month}) has available budget {$available}, proposed {$proposed} (overrun {$overrun})."
                );
            }
            if ($policy === 'ALLOW_WITH_JUSTIFICATION' && trim((string) $justification) === '') {
                throw new AccountingException(
                    "Budget overrun ({$overrun}) on Account #{$accountId} requires an explicit justification."
                );
            }
            $warning = "Budget exceeded by {$overrun} on Account #{$accountId} ({$year}-{$month}).";
        }

        return [
            'allowed'          => true,
            'policy'           => $policy,
            'budget_amount'    => $budgetAmount,
            'actual_amount'    => $actualAmount,
            'committed_amount' => $committedAmount,
            'available_budget' => $available,
            'proposed_amount'  => $proposed,
            'would_exceed'     => $wouldExceed,
            'overrun_amount'   => $overrun,
            'warning'          => $warning,
        ];
    }

    /**
     * Create a Purchase Commitment / Encumbrance reserving budget funds.
     */
    public function createCommitment(array $data): BudgetCommitment
    {
        $amount = round((float) ($data['amount'] ?? 0), 2);
        if ($amount <= 0) {
            throw new AccountingException('Commitment amount must be greater than zero.');
        }

        $accountId = (int) $data['account_id'];
        $year = (int) $data['year'];
        $month = (int) $data['month'];
        $sbuCode = $data['sbu_code'] ?? null;

        if (config('accounting.budget_control.enabled', false) || !empty($data['enforce_policy'])) {
            $this->checkBudgetAvailability(
                $accountId,
                $year,
                $month,
                $amount,
                $sbuCode,
                $data['justification'] ?? null,
                $data['enforce_policy'] ?? null
            );
        }

        $ref = $data['reference'] ?? ('PO-ENC-' . $year . str_pad((string) $month, 2, '0', STR_PAD_LEFT) . '-' . str_pad((string) (BudgetCommitment::count() + 1), 4, '0', STR_PAD_LEFT));

        return BudgetCommitment::create([
            'reference'       => $ref,
            'account_id'      => $accountId,
            'year'            => $year,
            'month'           => $month,
            'sbu_code'        => $sbuCode,
            'amount'          => $amount,
            'status'          => 'committed',
            'description'     => $data['description'] ?? null,
            'sourceable_type' => $data['sourceable_type'] ?? null,
            'sourceable_id'   => $data['sourceable_id'] ?? null,
        ]);
    }

    public function releaseCommitment(int $commitmentId, string $status = 'liquidated'): BudgetCommitment
    {
        if (!in_array($status, ['liquidated', 'released'], true)) {
            throw new AccountingException("Invalid release status '{$status}'. Expected 'liquidated' or 'released'.");
        }

        $commitment = BudgetCommitment::findOrFail($commitmentId);
        $commitment->update(['status' => $status]);

        return $commitment->fresh();
    }

    /**
     * Transfer budget allocation from one account to another within the same period.
     */
    public function transferBudget(
        int $fromAccountId,
        int $toAccountId,
        int $year,
        int $month,
        float $amount,
        ?string $sbuCode = null
    ): array {
        $amount = round($amount, 2);
        if ($amount <= 0) {
            throw new AccountingException('Transfer amount must be greater than zero.');
        }

        return DB::transaction(function () use ($fromAccountId, $toAccountId, $year, $month, $amount, $sbuCode) {
            $from = Budget::where('account_id', $fromAccountId)
                ->where('fiscal_year', $year)
                ->where('month', $month)
                ->where('sbu_code', $sbuCode)
                ->firstOrFail();

            if ($from->amount < $amount) {
                throw new AccountingException("Insufficient budget ({$from->amount}) in source account #{$fromAccountId} to transfer {$amount}.");
            }

            $from->update(['amount' => round($from->amount - $amount, 2)]);

            $to = Budget::firstOrCreate(
                ['account_id' => $toAccountId, 'fiscal_year' => $year, 'month' => $month, 'sbu_code' => $sbuCode],
                ['amount' => 0.00]
            );
            $to->update(['amount' => round($to->amount + $amount, 2)]);

            return [
                'from_budget' => $from->fresh(),
                'to_budget'   => $to->fresh(),
                'transferred' => $amount,
            ];
        });
    }

    /**
     * Roll forward unused remaining budget from one period into a subsequent period.
     */
    public function rollForwardUnusedBudget(
        int $accountId,
        int $fromYear,
        int $fromMonth,
        int $toYear,
        int $toMonth,
        ?string $sbuCode = null
    ): array {
        $check = $this->checkBudgetAvailability($accountId, $fromYear, $fromMonth, 0.0, $sbuCode);
        $unused = max(0.0, $check['available_budget']);

        if ($unused <= 0) {
            return ['rolled_forward' => 0.0, 'target_budget' => null];
        }

        $target = Budget::firstOrCreate(
            ['account_id' => $accountId, 'fiscal_year' => $toYear, 'month' => $toMonth, 'sbu_code' => $sbuCode],
            ['amount' => 0.00]
        );
        $target->update(['amount' => round($target->amount + $unused, 2)]);

        return [
            'rolled_forward' => $unused,
            'target_budget'  => $target->fresh(),
        ];
    }

    protected function getActualExpense(int $accountId, int $year, int $month, ?string $sbuCode): float
    {
        $prefix = config('accounting.table_prefix', 'fincore_');
        $start = Carbon::create($year, $month, 1)->startOfMonth()->format('Y-m-d H:i:s');
        $end = Carbon::create($year, $month, 1)->endOfMonth()->format('Y-m-d H:i:s');

        $query = DB::table($prefix . 'journal_entry_lines as lines')
            ->join($prefix . 'journal_entries as entries', 'lines.journal_entry_id', '=', 'entries.id')
            ->where('entries.status', JvStatus::POSTED->value)
            ->where('lines.account_id', $accountId)
            ->where('entries.date', '>=', $start)
            ->where('entries.date', '<=', $end);

        if ($sbuCode !== null) {
            $query->where('entries.sbu_code', $sbuCode);
        }

        $row = $query
            ->selectRaw("SUM(CASE WHEN lines.type = 'debit' THEN lines.amount ELSE 0 END) as d")
            ->selectRaw("SUM(CASE WHEN lines.type = 'credit' THEN lines.amount ELSE 0 END) as c")
            ->first();

        return round((float) ($row->d ?? 0) - (float) ($row->c ?? 0), 2);
    }
}
