<?php

namespace Nml\FinCore\Services;

class ComparativeStatementEngine
{
    /**
     * Generate a multi-period Comparative Income Statement (YoY, QoQ, Monthly, or Custom)
     * with absolute and percentage variance columns between consecutive periods.
     *
     * @param  array<int, array{label: string, start_date: string, end_date: string}> $periods
     */
    public function getComparativeIncomeStatement(array $periods, ?string $sbuCode = null): array
    {
        $ledger = app(LedgerEngine::class);
        $results = [];
        $previous = null;

        foreach ($periods as $p) {
            $pnl = $ledger->getIncomeStatement($p['start_date'], $p['end_date'], $sbuCode);
            $rev = round((float) $pnl['revenue']['total'], 2);
            $exp = round((float) $pnl['expenses']['total'], 2);
            $net = round((float) $pnl['net_income'], 2);

            $row = [
                'label'      => $p['label'],
                'start_date' => $p['start_date'],
                'end_date'   => $p['end_date'],
                'revenue'    => $rev,
                'expenses'   => $exp,
                'net_income' => $net,
                'variance'   => $previous === null ? null : [
                    'revenue_diff'        => round($rev - $previous['revenue'], 2),
                    'revenue_pct'         => $this->pctChange($previous['revenue'], $rev),
                    'expenses_diff'       => round($exp - $previous['expenses'], 2),
                    'expenses_pct'        => $this->pctChange($previous['expenses'], $exp),
                    'net_income_diff'     => round($net - $previous['net_income'], 2),
                    'net_income_pct'      => $this->pctChange($previous['net_income'], $net),
                ],
            ];

            $results[] = $row;
            $previous = $row;
        }

        return [
            'statement' => 'comparative_income_statement',
            'sbu_code'  => $sbuCode,
            'periods'   => $results,
        ];
    }

    /**
     * Generate a multi-date Comparative Balance Sheet (YoY, QoQ, Monthly, or Custom)
     * with absolute and percentage variance columns.
     *
     * @param  array<int, array{label: string, date: string}> $dates
     */
    public function getComparativeBalanceSheet(array $dates, ?string $sbuCode = null): array
    {
        $ledger = app(LedgerEngine::class);
        $results = [];
        $previous = null;

        foreach ($dates as $d) {
            $bs = $ledger->getBalanceSheet($d['date'], $sbuCode);
            $assets = round((float) $bs['assets']['total'], 2);
            $liab = round((float) $bs['liabilities']['total'], 2);
            $equity = round((float) $bs['equity']['total'], 2);

            $row = [
                'label'       => $d['label'],
                'date'        => $d['date'],
                'assets'      => $assets,
                'liabilities' => $liab,
                'equity'      => $equity,
                'is_balanced' => (bool) $bs['is_balanced'],
                'variance'    => $previous === null ? null : [
                    'assets_diff'      => round($assets - $previous['assets'], 2),
                    'assets_pct'       => $this->pctChange($previous['assets'], $assets),
                    'liabilities_diff' => round($liab - $previous['liabilities'], 2),
                    'liabilities_pct'  => $this->pctChange($previous['liabilities'], $liab),
                    'equity_diff'      => round($equity - $previous['equity'], 2),
                    'equity_pct'       => $this->pctChange($previous['equity'], $equity),
                ],
            ];

            $results[] = $row;
            $previous = $row;
        }

        return [
            'statement' => 'comparative_balance_sheet',
            'sbu_code'  => $sbuCode,
            'periods'   => $results,
        ];
    }

    protected function pctChange(float $prior, float $current): ?float
    {
        if (abs($prior) < 0.0001) {
            return null;
        }

        return round((($current - $prior) / abs($prior)) * 100, 2);
    }
}
