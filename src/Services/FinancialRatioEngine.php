<?php

namespace Nml\FinCore\Services;

use Carbon\Carbon;
use Nml\FinCore\Enums\AccountType;
use Nml\FinCore\Models\Account;

class FinancialRatioEngine
{
    /**
     * Compute Liquidity, Solvency, Profitability & Efficiency KPI ratios directly from ledger balances.
     */
    public function getFinancialRatios(string $startDate, string $endDate, ?string $sbuCode = null): array
    {
        $ledger = app(LedgerEngine::class);
        $pnl = $ledger->getIncomeStatement($startDate, $endDate, $sbuCode);
        $bs = $ledger->getBalanceSheet($endDate, $sbuCode);

        $days = max(1, (int) Carbon::parse($startDate)->diffInDays(Carbon::parse($endDate)) + 1);
        $accounts = Account::where('is_active', true)->get()->keyBy('id');
        $balances = $ledger->getBalancesForAccounts($accounts->pluck('id')->all(), $sbuCode, null, $endDate);
        $periodBalances = $ledger->getBalancesForAccounts($accounts->pluck('id')->all(), $sbuCode, $startDate, $endDate);

        $cashCodes = (array) config('accounting.cash_account_codes', ['1000', '1100']);
        $arCodes = (array) config('accounting.ar_account_codes', ['1200']);
        $apCodes = (array) config('accounting.ap_account_codes', ['2000']);

        $currentAssets = 0.0;
        $cashAndEquiv = 0.0;
        $inventory = 0.0;
        $receivables = 0.0;
        $currentLiabilities = 0.0;
        $payables = 0.0;
        $cogs = 0.0;
        $interestExpense = 0.0;

        foreach ($accounts as $acc) {
            $bal = (float) ($balances[$acc->id] ?? 0.0);
            $pBal = (float) ($periodBalances[$acc->id] ?? 0.0);
            $sub = strtolower((string) $acc->subtype);
            $nameLower = strtolower((string) $acc->name);

            if ($acc->type === AccountType::ASSET) {
                if (in_array($acc->code, $cashCodes, true) || in_array($sub, ['cash', 'bank'], true)) {
                    $cashAndEquiv += $bal;
                    $currentAssets += $bal;
                } elseif (in_array($acc->code, $arCodes, true) || $sub === 'receivable') {
                    $receivables += $bal;
                    $currentAssets += $bal;
                } elseif ($sub === 'inventory' || str_contains($nameLower, 'inventory')) {
                    $inventory += $bal;
                    $currentAssets += $bal;
                } elseif ($sub === 'current_asset') {
                    $currentAssets += $bal;
                }
            } elseif ($acc->type === AccountType::LIABILITY) {
                if (in_array($acc->code, $apCodes, true) || $sub === 'payable') {
                    $payables += $bal;
                    $currentLiabilities += $bal;
                } elseif ($sub === 'current_liability') {
                    $currentLiabilities += $bal;
                }
            } elseif ($acc->type === AccountType::EXPENSE) {
                if ($sub === 'cogs' || str_contains($nameLower, 'cost of goods') || str_contains($nameLower, 'cogs')) {
                    $cogs += $pBal;
                }
                if ($sub === 'interest' || str_contains($nameLower, 'interest')) {
                    $interestExpense += $pBal;
                }
            }
        }

        $totalAssets = (float) $bs['assets']['total'];
        $totalLiabilities = (float) $bs['liabilities']['total'];
        $totalEquity = (float) $bs['equity']['total'];
        $revenue = (float) $pnl['revenue']['total'];
        $netIncome = (float) $pnl['net_income'];
        $grossProfit = round($revenue - $cogs, 2);
        $ebit = round($netIncome + $interestExpense, 2);

        $safeDiv = static fn (float $num, float $den, int $scale = 2): ?float => abs($den) > 0.0001 ? round($num / $den, $scale) : null;

        return [
            'period' => ['start_date' => $startDate, 'end_date' => $endDate, 'days' => $days],
            'sbu_code' => $sbuCode,
            'liquidity' => [
                'current_ratio' => $safeDiv($currentAssets, $currentLiabilities),
                'quick_ratio'   => $safeDiv($currentAssets - $inventory, $currentLiabilities),
                'cash_ratio'    => $safeDiv($cashAndEquiv, $currentLiabilities),
            ],
            'solvency' => [
                'debt_to_equity'    => $safeDiv($totalLiabilities, $totalEquity),
                'debt_ratio'        => $safeDiv($totalLiabilities, $totalAssets),
                'interest_coverage' => $safeDiv($ebit, $interestExpense),
            ],
            'profitability' => [
                'gross_profit_margin_pct' => $safeDiv($grossProfit * 100, $revenue),
                'net_profit_margin_pct'   => $safeDiv($netIncome * 100, $revenue),
                'roa_pct'                 => $safeDiv($netIncome * 100, $totalAssets),
                'roe_pct'                 => $safeDiv($netIncome * 100, $totalEquity),
            ],
            'efficiency' => [
                'asset_turnover' => $safeDiv($revenue, $totalAssets),
                'dso_days'       => $safeDiv($receivables * $days, $revenue),
                'dpo_days'       => $safeDiv($payables * $days, $cogs > 0 ? $cogs : (float) $pnl['expenses']['total']),
            ],
            'raw_metrics' => [
                'revenue'             => round($revenue, 2),
                'gross_profit'        => $grossProfit,
                'net_income'          => round($netIncome, 2),
                'total_assets'        => round($totalAssets, 2),
                'current_assets'      => round($currentAssets, 2),
                'total_liabilities'   => round($totalLiabilities, 2),
                'current_liabilities' => round($currentLiabilities, 2),
                'total_equity'        => round($totalEquity, 2),
            ],
        ];
    }

    /**
     * Compute historical KPI trends across multiple period windows.
     *
     * @param  array<int, array{label: string, start_date: string, end_date: string}> $periods
     */
    public function getRatioTrends(array $periods, ?string $sbuCode = null): array
    {
        $trends = [];
        foreach ($periods as $p) {
            $trends[$p['label']] = $this->getFinancialRatios($p['start_date'], $p['end_date'], $sbuCode);
        }

        return $trends;
    }
}
