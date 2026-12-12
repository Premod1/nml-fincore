<?php

namespace Nml\FinCore\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Nml\FinCore\Enums\AccountType;
use Nml\FinCore\Enums\JvStatus;
use Nml\FinCore\Enums\SegmentDimension;
use Nml\FinCore\Exceptions\AccountingException;
use Nml\FinCore\Models\Account;
use Nml\FinCore\Models\AccountingSegment;
use Nml\FinCore\Models\JournalEntry;
use Nml\FinCore\Models\SegmentBudget;

class DimensionAccountingEngine
{
    /**
     * Register a Cost Center, Profit Center, Department, or Project segment.
     *
     * @throws AccountingException
     */
    public function createSegment(array $data): AccountingSegment
    {
        $dimension = $this->resolveDimension($data['dimension'] ?? null);

        $code = trim((string) ($data['code'] ?? ''));
        $name = trim((string) ($data['name'] ?? ''));

        if ($code === '' || $name === '') {
            throw new AccountingException('Segment code and name are required.');
        }

        return AccountingSegment::updateOrCreate(
            [
                'dimension' => $dimension->value,
                'code'      => $code,
            ],
            [
                'name'      => $name,
                'parent_id' => $data['parent_id'] ?? null,
                'sbu_code'  => $data['sbu_code'] ?? null,
                'is_active' => $data['is_active'] ?? true,
                'metadata'  => $data['metadata'] ?? null,
            ]
        );
    }

    /**
     * Validate mandatory segment tagging rules and registered segment checks before posting a JournalEntry.
     *
     * @throws AccountingException
     */
    public function validateEntrySegments(JournalEntry $entry): void
    {
        $enforceGlobal = (bool) config('accounting.dimensions.enforce_mandatory_segments', false);
        $validateRegistered = (bool) config('accounting.dimensions.validate_registered_segments', false);
        $mandatoryByType = (array) config('accounting.dimensions.mandatory_by_account_type', []);

        $lines = $entry->lines()->with('account')->get();

        foreach ($lines as $line) {
            $account = $line->account;
            if (!$account) {
                continue;
            }

            // Collect required dimensions from per-account rules + global account classification rules
            $required = [];

            if (is_array($account->required_dimensions) && !empty($account->required_dimensions)) {
                $required = array_merge($required, $account->required_dimensions);
            }

            if ($enforceGlobal) {
                $typeKey = $account->type instanceof AccountType
                    ? $account->type->value
                    : (string) $account->type;

                if (!empty($mandatoryByType[$typeKey]) && is_array($mandatoryByType[$typeKey])) {
                    $required = array_merge($required, $mandatoryByType[$typeKey]);
                }
            }

            $required = array_unique($required);

            foreach ($required as $dimValue) {
                $dimension = $this->resolveDimension($dimValue);
                $column = $dimension->columnName();
                $taggedValue = $line->{$column};

                if ($taggedValue === null || trim((string) $taggedValue) === '') {
                    throw new AccountingException(
                        "Mandatory segment '{$dimension->value}' is missing on account '{$account->code} - {$account->name}'."
                    );
                }
            }

            // Optionally validate that all provided segment codes exist and are active in accounting_segments
            if ($validateRegistered) {
                foreach (SegmentDimension::cases() as $dimension) {
                    $column = $dimension->columnName();
                    $taggedValue = $line->{$column};
                    if ($taggedValue !== null && trim((string) $taggedValue) !== '') {
                        $exists = AccountingSegment::where('dimension', $dimension->value)
                            ->where('code', $taggedValue)
                            ->where('is_active', true)
                            ->exists();

                        if (!$exists) {
                            throw new AccountingException(
                                "Segment '{$taggedValue}' for dimension '{$dimension->value}' is not registered or is inactive."
                            );
                        }
                    }
                }
            }
        }
    }

    /**
     * Generate a Segment-Level Income Statement (P&L) filtered by any combination of
     * cost_center, profit_center, department, project, and optional sbu_code.
     *
     * @param  array<string, string> $segments e.g. ['profit_center' => 'PC-RETAIL', 'project' => 'PRJ-01']
     * @return array{
     *   period: array{start_date: string, end_date: string},
     *   segments: array<string, string>,
     *   sbu_code: string|null,
     *   revenue: array{accounts: array<int, array<string, mixed>>, total: float},
     *   expenses: array{accounts: array<int, array<string, mixed>>, total: float},
     *   net_income: float
     * }
     */
    public function getSegmentIncomeStatement(
        string $startDate,
        string $endDate,
        array $segments = [],
        ?string $sbuCode = null
    ): array {
        $prefix = config('accounting.table_prefix', 'fincore_');
        $start = Carbon::parse($startDate)->startOfDay()->format('Y-m-d H:i:s');
        $end = Carbon::parse($endDate)->endOfDay()->format('Y-m-d H:i:s');

        $normalizedFilters = $this->normalizeSegmentFilters($segments);

        $query = DB::table($prefix . 'journal_entry_lines as lines')
            ->join($prefix . 'journal_entries as entries', 'lines.journal_entry_id', '=', 'entries.id')
            ->join($prefix . 'accounts as accounts', 'lines.account_id', '=', 'accounts.id')
            ->where('entries.status', JvStatus::POSTED->value)
            ->whereIn('accounts.type', [AccountType::REVENUE->value, AccountType::EXPENSE->value])
            ->where('entries.date', '>=', $start)
            ->where('entries.date', '<=', $end);

        if ($sbuCode) {
            $query->where('entries.sbu_code', $sbuCode);
        }

        foreach ($normalizedFilters as $dim => $code) {
            $column = $this->resolveDimension($dim)->columnName();
            $query->where("lines.{$column}", $code);
        }

        $rows = $query->select(
                'accounts.id',
                'accounts.code',
                'accounts.name',
                'accounts.type'
            )
            ->selectRaw("SUM(CASE WHEN lines.type = 'debit' THEN lines.amount ELSE 0 END) as total_debit")
            ->selectRaw("SUM(CASE WHEN lines.type = 'credit' THEN lines.amount ELSE 0 END) as total_credit")
            ->groupBy('accounts.id', 'accounts.code', 'accounts.name', 'accounts.type')
            ->orderBy('accounts.code')
            ->get();

        $revenueAccounts = [];
        $expenseAccounts = [];
        $totalRevenue = 0.0;
        $totalExpenses = 0.0;

        foreach ($rows as $row) {
            $debits = (float) $row->total_debit;
            $credits = (float) $row->total_credit;

            if ($row->type === AccountType::REVENUE->value) {
                $balance = round($credits - $debits, 2);
                if (abs($balance) > 0.0001) {
                    $revenueAccounts[] = [
                        'account_id' => $row->id,
                        'code'       => $row->code,
                        'name'       => $row->name,
                        'balance'    => $balance,
                    ];
                    $totalRevenue = round($totalRevenue + $balance, 2);
                }
            } else {
                $balance = round($debits - $credits, 2);
                if (abs($balance) > 0.0001) {
                    $expenseAccounts[] = [
                        'account_id' => $row->id,
                        'code'       => $row->code,
                        'name'       => $row->name,
                        'balance'    => $balance,
                    ];
                    $totalExpenses = round($totalExpenses + $balance, 2);
                }
            }
        }

        return [
            'period'     => [
                'start_date' => Carbon::parse($startDate)->toDateString(),
                'end_date'   => Carbon::parse($endDate)->toDateString(),
            ],
            'segments'   => $normalizedFilters,
            'sbu_code'   => $sbuCode,
            'revenue'    => [
                'accounts' => $revenueAccounts,
                'total'    => $totalRevenue,
            ],
            'expenses'   => [
                'accounts' => $expenseAccounts,
                'total'    => $totalExpenses,
            ],
            'net_income' => round($totalRevenue - $totalExpenses, 2),
        ];
    }

    /**
     * Generate a breakdown P&L summary across every segment value of a given dimension
     * (e.g., profitability by profit_center or spend by cost_center / project / department).
     *
     * @return array{
     *   dimension: string,
     *   period: array{start_date: string, end_date: string},
     *   sbu_code: string|null,
     *   segments: array<string, array{segment_code: string, segment_name: string, revenue: float, expenses: float, net_income: float}>,
     *   totals: array{revenue: float, expenses: float, net_income: float}
     * }
     */
    public function getSegmentBreakdownReport(
        string $dimension,
        string $startDate,
        string $endDate,
        ?string $sbuCode = null
    ): array {
        $dimEnum = $this->resolveDimension($dimension);
        $column = $dimEnum->columnName();
        $prefix = config('accounting.table_prefix', 'fincore_');
        $start = Carbon::parse($startDate)->startOfDay()->format('Y-m-d H:i:s');
        $end = Carbon::parse($endDate)->endOfDay()->format('Y-m-d H:i:s');

        $query = DB::table($prefix . 'journal_entry_lines as lines')
            ->join($prefix . 'journal_entries as entries', 'lines.journal_entry_id', '=', 'entries.id')
            ->join($prefix . 'accounts as accounts', 'lines.account_id', '=', 'accounts.id')
            ->where('entries.status', JvStatus::POSTED->value)
            ->whereIn('accounts.type', [AccountType::REVENUE->value, AccountType::EXPENSE->value])
            ->where('entries.date', '>=', $start)
            ->where('entries.date', '<=', $end);

        if ($sbuCode) {
            $query->where('entries.sbu_code', $sbuCode);
        }

        $rows = $query->select("lines.{$column} as segment_code", 'accounts.type')
            ->selectRaw("SUM(CASE WHEN lines.type = 'debit' THEN lines.amount ELSE 0 END) as total_debit")
            ->selectRaw("SUM(CASE WHEN lines.type = 'credit' THEN lines.amount ELSE 0 END) as total_credit")
            ->groupBy("lines.{$column}", 'accounts.type')
            ->get();

        $registeredNames = AccountingSegment::where('dimension', $dimEnum->value)
            ->pluck('name', 'code')
            ->all();

        $segments = [];
        $grandRevenue = 0.0;
        $grandExpenses = 0.0;

        foreach ($rows as $row) {
            $code = ($row->segment_code !== null && trim((string) $row->segment_code) !== '')
                ? (string) $row->segment_code
                : 'UNALLOCATED';

            if (!isset($segments[$code])) {
                $segments[$code] = [
                    'segment_code' => $code,
                    'segment_name' => $code === 'UNALLOCATED' ? 'Unallocated' : ($registeredNames[$code] ?? $code),
                    'revenue'      => 0.0,
                    'expenses'     => 0.0,
                    'net_income'   => 0.0,
                ];
            }

            $debits = (float) $row->total_debit;
            $credits = (float) $row->total_credit;

            if ($row->type === AccountType::REVENUE->value) {
                $rev = round($credits - $debits, 2);
                $segments[$code]['revenue'] = round($segments[$code]['revenue'] + $rev, 2);
                $grandRevenue = round($grandRevenue + $rev, 2);
            } else {
                $exp = round($debits - $credits, 2);
                $segments[$code]['expenses'] = round($segments[$code]['expenses'] + $exp, 2);
                $grandExpenses = round($grandExpenses + $exp, 2);
            }

            $segments[$code]['net_income'] = round($segments[$code]['revenue'] - $segments[$code]['expenses'], 2);
        }

        ksort($segments);

        return [
            'dimension' => $dimEnum->value,
            'period'    => [
                'start_date' => Carbon::parse($startDate)->toDateString(),
                'end_date'   => Carbon::parse($endDate)->toDateString(),
            ],
            'sbu_code'  => $sbuCode,
            'segments'  => $segments,
            'totals'    => [
                'revenue'    => $grandRevenue,
                'expenses'   => $grandExpenses,
                'net_income' => round($grandRevenue - $grandExpenses, 2),
            ],
        ];
    }

    /**
     * Set or update a monthly budget target for a specific account and segment (e.g., Cost Center).
     */
    public function setSegmentBudget(
        int $accountId,
        string $dimension,
        string $segmentCode,
        int $year,
        int $month,
        float $amount,
        ?string $sbuCode = null
    ): SegmentBudget {
        $dimEnum = $this->resolveDimension($dimension);

        if ($month < 1 || $month > 12) {
            throw new AccountingException("Month must be between 1 and 12 (got {$month}).");
        }

        if (!Account::find($accountId)) {
            throw new AccountingException("Invalid accountId ({$accountId}).");
        }

        return SegmentBudget::updateOrCreate(
            [
                'account_id'   => $accountId,
                'dimension'    => $dimEnum->value,
                'segment_code' => $segmentCode,
                'year'         => $year,
                'month'        => $month,
            ],
            [
                'amount'   => round($amount, 4),
                'sbu_code' => $sbuCode,
            ]
        );
    }

    /**
     * Generate a Cost Center (or any dimension) Budget vs. Actual variance report for a given month.
     *
     * @return array<int, array{
     *   dimension: string,
     *   segment_code: string,
     *   account_id: int,
     *   account_code: string,
     *   account_name: string,
     *   account_type: string,
     *   budget_amount: float,
     *   actual_amount: float,
     *   variance: float,
     *   variance_percentage: float,
     *   status: string
     * }>
     */
    public function getCostCenterVarianceReport(
        int $year,
        int $month,
        ?string $segmentCode = null,
        string $dimension = 'cost_center',
        ?string $sbuCode = null
    ): array {
        $dimEnum = $this->resolveDimension($dimension);
        $column = $dimEnum->columnName();
        $prefix = config('accounting.table_prefix', 'fincore_');

        $startDate = Carbon::create($year, $month, 1)->startOfMonth()->format('Y-m-d H:i:s');
        $endDate = Carbon::create($year, $month, 1)->endOfMonth()->format('Y-m-d H:i:s');

        $budgetsQuery = SegmentBudget::with('account')
            ->where('dimension', $dimEnum->value)
            ->where('year', $year)
            ->where('month', $month);

        if ($segmentCode !== null) {
            $budgetsQuery->where('segment_code', $segmentCode);
        }
        if ($sbuCode !== null) {
            $budgetsQuery->where('sbu_code', $sbuCode);
        }

        $budgets = $budgetsQuery->get();
        $report = [];

        foreach ($budgets as $budget) {
            $account = $budget->account;
            if (!$account) {
                continue;
            }

            $actualQuery = DB::table($prefix . 'journal_entry_lines as lines')
                ->join($prefix . 'journal_entries as entries', 'lines.journal_entry_id', '=', 'entries.id')
                ->where('entries.status', JvStatus::POSTED->value)
                ->where('lines.account_id', $account->id)
                ->where("lines.{$column}", $budget->segment_code)
                ->where('entries.date', '>=', $startDate)
                ->where('entries.date', '<=', $endDate);

            if ($sbuCode !== null) {
                $actualQuery->where('entries.sbu_code', $sbuCode);
            }

            $totals = $actualQuery
                ->selectRaw("SUM(CASE WHEN lines.type = 'debit' THEN lines.amount ELSE 0 END) as total_debit")
                ->selectRaw("SUM(CASE WHEN lines.type = 'credit' THEN lines.amount ELSE 0 END) as total_credit")
                ->first();

            $debits = (float) ($totals->total_debit ?? 0);
            $credits = (float) ($totals->total_credit ?? 0);

            $isRevenue = $account->type === AccountType::REVENUE;
            $actualAmount = round($isRevenue ? ($credits - $debits) : ($debits - $credits), 2);
            $budgetAmount = round((float) $budget->amount, 2);

            // For expenses: under-budget is favorable (budget - actual >= 0).
            // For revenue: over-budget is favorable (actual - budget >= 0).
            $variance = round($isRevenue ? ($actualAmount - $budgetAmount) : ($budgetAmount - $actualAmount), 2);
            $variancePct = $budgetAmount > 0 ? round(($variance / $budgetAmount) * 100, 2) : 0.0;

            $report[] = [
                'dimension'           => $dimEnum->value,
                'segment_code'        => $budget->segment_code,
                'account_id'          => $account->id,
                'account_code'        => $account->code,
                'account_name'        => $account->name,
                'account_type'        => $account->type->value,
                'budget_amount'       => $budgetAmount,
                'actual_amount'       => $actualAmount,
                'variance'            => $variance,
                'variance_percentage' => $variancePct,
                'status'              => $variance >= 0 ? 'Favorable' : 'Unfavorable',
            ];
        }

        return $report;
    }

    /**
     * @param  array<string, string> $segments
     * @return array<string, string>
     */
    protected function normalizeSegmentFilters(array $segments): array
    {
        $normalized = [];
        foreach ($segments as $key => $value) {
            if ($value === null || trim((string) $value) === '') {
                continue;
            }
            $dimKey = str_ends_with($key, '_code') ? substr($key, 0, -5) : $key;
            $dim = $this->resolveDimension($dimKey);
            $normalized[$dim->value] = trim((string) $value);
        }

        return $normalized;
    }

    protected function resolveDimension(?string $value): SegmentDimension
    {
        $enum = $value ? SegmentDimension::tryFrom($value) : null;
        if (!$enum) {
            throw new AccountingException(
                "Invalid segment dimension '{$value}'. Expected 'cost_center', 'profit_center', 'department', or 'project'."
            );
        }

        return $enum;
    }
}
