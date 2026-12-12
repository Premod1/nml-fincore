<?php

namespace Nml\FinCore\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Nml\FinCore\Enums\JvType;
use Nml\FinCore\Exceptions\AccountingException;
use Nml\FinCore\Models\JournalEntry;
use Nml\FinCore\Models\PettyCashFund;
use Nml\FinCore\Models\PettyCashVoucher;

class PettyCashEngine
{
    /**
     * Create a Petty Cash Imprest Fund and optionally post its initial float funding from Bank.
     */
    public function createFund(array $data, bool $postInitialFunding = true): PettyCashFund
    {
        $floatLimit = round((float) ($data['float_limit'] ?? 0), 2);
        if ($floatLimit <= 0) {
            throw new AccountingException('Petty cash float_limit must be greater than zero.');
        }

        return DB::transaction(function () use ($data, $floatLimit, $postInitialFunding) {
            $code = $data['code'] ?? ('PCF-' . str_pad((string) (PettyCashFund::count() + 1), 3, '0', STR_PAD_LEFT));
            $threshold = isset($data['replenishment_threshold'])
                ? round((float) $data['replenishment_threshold'], 2)
                : round($floatLimit * 0.25, 2);

            $fund = PettyCashFund::create([
                'code'                    => $code,
                'name'                    => $data['name'],
                'petty_cash_account_id'   => (int) $data['petty_cash_account_id'],
                'funding_bank_account_id' => (int) $data['funding_bank_account_id'],
                'custodian_user_id'       => $data['custodian_user_id'] ?? null,
                'custodian_name'          => $data['custodian_name'] ?? null,
                'float_limit'             => $floatLimit,
                'current_balance'         => $floatLimit,
                'replenishment_threshold' => $threshold,
                'sbu_code'                => $data['sbu_code'] ?? null,
                'is_active'               => true,
            ]);

            if ($postInitialFunding) {
                $entry = app(LedgerEngine::class)->createJournalEntry([
                    'date'        => Carbon::parse($data['date'] ?? now())->toDateString(),
                    'reference'   => "{$code}-INIT",
                    'type'        => JvType::GENERAL->value,
                    'description' => "Initial imprest float funding for {$fund->name}",
                    'sbu_code'    => $fund->sbu_code,
                    'lines'       => [
                        ['account_id' => $fund->petty_cash_account_id, 'type' => 'debit', 'amount' => $floatLimit],
                        ['account_id' => $fund->funding_bank_account_id, 'type' => 'credit', 'amount' => $floatLimit],
                    ],
                ]);
                $entry->post();
            }

            return $fund->fresh();
        });
    }

    /**
     * Record a petty cash disbursement voucher (Dr Expense, Cr Petty Cash) and optionally auto-replenish
     * if the balance dips at or below `replenishment_threshold`.
     *
     * @return array{voucher: PettyCashVoucher, fund: PettyCashFund, needs_replenishment: bool, replenishment_entry: ?JournalEntry}
     */
    public function recordVoucher(int $fundId, array $data, bool $autoReplenish = false): array
    {
        $amount = round((float) ($data['amount'] ?? 0), 2);
        if ($amount <= 0) {
            throw new AccountingException('Petty cash voucher amount must be greater than zero.');
        }

        return DB::transaction(function () use ($fundId, $data, $amount, $autoReplenish) {
            $fund = PettyCashFund::lockForUpdate()->findOrFail($fundId);
            if (!$fund->is_active) {
                throw new AccountingException("Petty cash fund '{$fund->code}' is inactive.");
            }
            if ($amount > $fund->current_balance + 0.005) {
                throw new AccountingException("Insufficient petty cash balance ({$fund->current_balance}) for disbursement of {$amount}.");
            }

            $date = Carbon::parse($data['date'] ?? now())->toDateString();
            $voucherNo = $data['voucher_number'] ?? ('PCV-' . $fund->code . '-' . str_pad((string) (PettyCashVoucher::count() + 1), 5, '0', STR_PAD_LEFT));

            $entry = app(LedgerEngine::class)->createJournalEntry([
                'date'        => $date,
                'reference'   => $voucherNo,
                'type'        => JvType::GENERAL->value,
                'description' => $data['description'] ?? "Petty cash disbursement {$voucherNo}",
                'sbu_code'    => $fund->sbu_code,
                'lines'       => [
                    ['account_id' => (int) $data['expense_account_id'], 'type' => 'debit', 'amount' => $amount, 'description' => $data['description'] ?? $voucherNo],
                    ['account_id' => $fund->petty_cash_account_id, 'type' => 'credit', 'amount' => $amount, 'description' => "Petty cash paid to " . ($data['payee'] ?? 'Custodian')],
                ],
            ]);
            $entry->post();

            $voucher = PettyCashVoucher::create([
                'fund_id'            => $fund->id,
                'voucher_number'     => $voucherNo,
                'date'               => $date,
                'expense_account_id' => (int) $data['expense_account_id'],
                'amount'             => $amount,
                'payee'              => $data['payee'] ?? null,
                'receipt_reference'  => $data['receipt_reference'] ?? null,
                'description'        => $data['description'] ?? null,
                'journal_entry_id'   => $entry->id,
                'is_replenished'     => false,
            ]);

            $fund->update(['current_balance' => round($fund->current_balance - $amount, 2)]);
            $fund->refresh();

            $needsReplenishment = $fund->needsReplenishment();
            $replenishmentEntry = null;

            if ($autoReplenish && $needsReplenishment) {
                $replenishmentEntry = $this->replenishFund($fund->id, $date);
                $fund->refresh();
                $needsReplenishment = false;
            }

            return [
                'voucher'             => $voucher->fresh(['journalEntry']),
                'fund'                => $fund,
                'needs_replenishment' => $needsReplenishment,
                'replenishment_entry' => $replenishmentEntry,
            ];
        });
    }

    /**
     * Replenish an imprest petty cash fund back to its `float_limit` from its funding bank account.
     */
    public function replenishFund(int $fundId, ?string $date = null): ?JournalEntry
    {
        return DB::transaction(function () use ($fundId, $date) {
            $fund = PettyCashFund::lockForUpdate()->findOrFail($fundId);
            $shortfall = round($fund->float_limit - $fund->current_balance, 2);

            if ($shortfall <= 0.005) {
                return null;
            }

            $dateStr = $date ? Carbon::parse($date)->toDateString() : now()->toDateString();

            $entry = app(LedgerEngine::class)->createJournalEntry([
                'date'        => $dateStr,
                'reference'   => "{$fund->code}-REPL-" . date('Ymd', strtotime($dateStr)),
                'type'        => JvType::GENERAL->value,
                'description' => "Imprest replenishment for {$fund->name} (Restoring float to {$fund->float_limit})",
                'sbu_code'    => $fund->sbu_code,
                'lines'       => [
                    ['account_id' => $fund->petty_cash_account_id, 'type' => 'debit', 'amount' => $shortfall],
                    ['account_id' => $fund->funding_bank_account_id, 'type' => 'credit', 'amount' => $shortfall],
                ],
            ]);
            $entry->post();

            $fund->vouchers()->where('is_replenished', false)->update(['is_replenished' => true]);
            $fund->update(['current_balance' => $fund->float_limit]);

            return $entry->fresh(['lines']);
        });
    }
}
