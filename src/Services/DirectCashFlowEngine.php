<?php

namespace Nml\FinCore\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Nml\FinCore\Enums\JvStatus;
use Nml\FinCore\Models\Account;

class DirectCashFlowEngine
{
    /**
     * Generate a Direct Method Statement of Cash Flows with Net Income reconciliation matrix.
     */
    public function getDirectCashFlowStatement(
        string $startDate,
        string $endDate,
        ?string $sbuCode = null
    ): array {
        $prefix = config('accounting.table_prefix', 'fincore_');
        $cashCodes = (array) config('accounting.cash_account_codes', ['1000', '1100']);
        $startDt = Carbon::parse($startDate)->startOfDay()->format('Y-m-d H:i:s');
        $endDt = Carbon::parse($endDate)->endOfDay()->format('Y-m-d H:i:s');
        $beforeStartDt = Carbon::parse($startDate)->subDay()->endOfDay()->format('Y-m-d H:i:s');

        $cashAccountIds = Account::where(function ($q) use ($cashCodes) {
            $q->whereIn('code', $cashCodes)->orWhereIn('subtype', ['cash', 'bank']);
        })->pluck('id')->all();

        $ledgerEngine = app(LedgerEngine::class);
        $begBalances = $ledgerEngine->getBalancesForAccounts($cashAccountIds, $sbuCode, null, $beforeStartDt);
        $endBalances = $ledgerEngine->getBalancesForAccounts($cashAccountIds, $sbuCode, null, $endDt);

        $beginningCash = round(array_sum($begBalances), 2);
        $endingCash = round(array_sum($endBalances), 2);

        $query = DB::table($prefix . 'journal_entry_lines as lines')
            ->join($prefix . 'journal_entries as entries', 'lines.journal_entry_id', '=', 'entries.id')
            ->where('entries.status', JvStatus::POSTED->value)
            ->whereIn('lines.account_id', $cashAccountIds)
            ->where('entries.date', '>=', $startDt)
            ->where('entries.date', '<=', $endDt);

        if ($sbuCode) {
            $query->where('entries.sbu_code', $sbuCode);
        }

        $rows = $query->select('lines.cash_flow_tag', 'lines.type', 'lines.amount')->get();

        $operating = [
            'customer_receipts' => 0.0,
            'supplier_payments' => 0.0,
            'employee_wages'    => 0.0,
            'taxes_paid'        => 0.0,
            'other_operating'   => 0.0,
        ];
        $investing = [
            'investing_inflow'  => 0.0,
            'investing_outflow' => 0.0,
        ];
        $financing = [
            'financing_inflow'  => 0.0,
            'financing_outflow' => 0.0,
        ];

        foreach ($rows as $row) {
            // For Cash/Bank Asset accounts: Debit = cash inflow (+), Credit = cash outflow (-)
            $signed = $row->type === 'debit' ? (float) $row->amount : -(float) $row->amount;
            $tag = strtolower(trim((string) ($row->cash_flow_tag ?? '')));

            if (array_key_exists($tag, $operating)) {
                $operating[$tag] = round($operating[$tag] + $signed, 2);
            } elseif (array_key_exists($tag, $investing)) {
                $investing[$tag] = round($investing[$tag] + $signed, 2);
            } elseif (array_key_exists($tag, $financing)) {
                $financing[$tag] = round($financing[$tag] + $signed, 2);
            } else {
                $operating['other_operating'] = round($operating['other_operating'] + $signed, 2);
            }
        }

        $operatingTotal = round(array_sum($operating), 2);
        $investingTotal = round(array_sum($investing), 2);
        $financingTotal = round(array_sum($financing), 2);
        $netChange = round($operatingTotal + $investingTotal + $financingTotal, 2);

        $pnl = $ledgerEngine->getIncomeStatement($startDate, $endDate, $sbuCode);
        $netIncome = round((float) $pnl['net_income'], 2);
        $tolerance = (float) config('accounting.rounding_tolerance', 0.005);

        return [
            'method' => 'direct',
            'period' => [
                'start_date' => Carbon::parse($startDate)->toDateString(),
                'end_date'   => Carbon::parse($endDate)->toDateString(),
            ],
            'sbu_code'             => $sbuCode,
            'operating_activities' => array_merge($operating, ['total' => $operatingTotal]),
            'investing_activities' => array_merge($investing, ['total' => $investingTotal]),
            'financing_activities' => array_merge($financing, ['total' => $financingTotal]),
            'net_increase_decrease' => $netChange,
            'beginning_cash'        => $beginningCash,
            'ending_cash'           => $endingCash,
            'is_reconciled'         => abs(($beginningCash + $netChange) - $endingCash) <= $tolerance,
            'reconciliation_matrix' => [
                'net_income'                           => $netIncome,
                'net_operating_cash_flow'              => $operatingTotal,
                'non_cash_and_working_capital_variance' => round($operatingTotal - $netIncome, 2),
            ],
        ];
    }
}
