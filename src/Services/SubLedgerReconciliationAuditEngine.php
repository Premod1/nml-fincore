<?php

namespace Nml\FinCore\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Nml\FinCore\Enums\JvStatus;
use Nml\FinCore\Models\Account;
use Nml\FinCore\Models\DepreciationLog;
use Nml\FinCore\Models\FixedAsset;

class SubLedgerReconciliationAuditEngine
{
    /**
     * Cross-verify AR, AP, and Fixed Asset sub-ledgers against General Ledger control accounts
     * and highlight orphan/untagged outlier transactions causing discrepancies.
     */
    public function runAudit(string $asOfDate): array
    {
        $dateStr = Carbon::parse($asOfDate)->toDateString();
        $endDt = Carbon::parse($asOfDate)->endOfDay()->format('Y-m-d H:i:s');
        $prefix = config('accounting.table_prefix', 'fincore_');
        $tolerance = (float) config('accounting.rounding_tolerance', 0.005);
        $ledger = app(LedgerEngine::class);

        // 1. AR Sub-Ledger vs GL Control
        $arCodes = (array) config('accounting.ar_account_codes', ['1200']);
        $arIds = Account::where(fn ($q) => $q->whereIn('code', $arCodes)->orWhere('subtype', 'receivable'))->pluck('id')->all();
        $arGlBalance = round(array_sum($ledger->getBalancesForAccounts($arIds, null, null, $endDt)), 2);
        $arSubLedger = $this->computePartnerTaggedBalance($arIds, $endDt, true);
        $arOutliers = $this->findUntaggedControlLineOutliers($arIds, $endDt);
        $arDiff = round($arGlBalance - $arSubLedger, 2);

        // 2. AP Sub-Ledger vs GL Control
        $apCodes = (array) config('accounting.ap_account_codes', ['2000']);
        $apIds = Account::where(fn ($q) => $q->whereIn('code', $apCodes)->orWhere('subtype', 'payable'))->pluck('id')->all();
        $apGlBalance = round(array_sum($ledger->getBalancesForAccounts($apIds, null, null, $endDt)), 2);
        $apSubLedger = $this->computePartnerTaggedBalance($apIds, $endDt, false);
        $apOutliers = $this->findUntaggedControlLineOutliers($apIds, $endDt);
        $apDiff = round($apGlBalance - $apSubLedger, 2);

        // 3. Fixed Asset Register NBV vs GL Asset & Accumulated Depreciation Control Accounts
        $activeAssets = FixedAsset::where('status', 'active')
            ->whereDate('purchase_date', '<=', $dateStr)
            ->get();

        $registerCost = round((float) $activeAssets->sum('purchase_cost'), 2);
        $registerAccumDep = round((float) DepreciationLog::whereIn('fixed_asset_id', $activeAssets->pluck('id'))
            ->whereDate('depreciation_date', '<=', $dateStr)
            ->whereHas('journalEntry', fn ($q) => $q->where('status', JvStatus::POSTED))
            ->sum('amount'), 2);
        $registerNbv = round($registerCost - $registerAccumDep, 2);

        $assetAccIds = $activeAssets->pluck('asset_account_id')->unique()->filter()->all();
        $accumAccIds = $activeAssets->pluck('accumulated_depreciation_account_id')->unique()->filter()->all();

        $glAssetCost = round(array_sum($ledger->getBalancesForAccounts($assetAccIds, null, null, $endDt)), 2);
        // Contra-asset normally carries credit balance, so getBalancesForAccounts returns negative for asset-type contra account
        $glAccumRaw = array_sum($ledger->getBalancesForAccounts($accumAccIds, null, null, $endDt));
        $glNbv = round($glAssetCost + $glAccumRaw, 2);
        $faDiff = round($glNbv - $registerNbv, 2);

        $isHealthy = abs($arDiff) <= $tolerance && abs($apDiff) <= $tolerance && abs($faDiff) <= $tolerance;

        return [
            'as_of_date' => $dateStr,
            'is_healthy' => $isHealthy,
            'accounts_receivable' => [
                'gl_control_balance' => $arGlBalance,
                'sub_ledger_balance' => $arSubLedger,
                'discrepancy'        => $arDiff,
                'is_reconciled'      => abs($arDiff) <= $tolerance,
                'outliers'           => $arOutliers,
            ],
            'accounts_payable' => [
                'gl_control_balance' => $apGlBalance,
                'sub_ledger_balance' => $apSubLedger,
                'discrepancy'        => $apDiff,
                'is_reconciled'      => abs($apDiff) <= $tolerance,
                'outliers'           => $apOutliers,
            ],
            'fixed_assets' => [
                'gl_net_book_value'       => $glNbv,
                'register_net_book_value' => $registerNbv,
                'register_cost'           => $registerCost,
                'register_accumulated'    => $registerAccumDep,
                'discrepancy'             => $faDiff,
                'is_reconciled'           => abs($faDiff) <= $tolerance,
            ],
        ];
    }

    protected function computePartnerTaggedBalance(array $accountIds, string $endDt, bool $isDebitNormal): float
    {
        if (empty($accountIds)) {
            return 0.0;
        }
        $prefix = config('accounting.table_prefix', 'fincore_');

        $row = DB::table($prefix . 'journal_entry_lines as lines')
            ->join($prefix . 'journal_entries as entries', 'lines.journal_entry_id', '=', 'entries.id')
            ->where('entries.status', JvStatus::POSTED->value)
            ->whereIn('lines.account_id', $accountIds)
            ->whereNotNull('lines.partnerable_id')
            ->where('entries.date', '<=', $endDt)
            ->selectRaw("SUM(CASE WHEN lines.type = 'debit' THEN lines.amount ELSE 0 END) as d")
            ->selectRaw("SUM(CASE WHEN lines.type = 'credit' THEN lines.amount ELSE 0 END) as c")
            ->first();

        $d = (float) ($row->d ?? 0);
        $c = (float) ($row->c ?? 0);

        return round($isDebitNormal ? ($d - $c) : ($c - $d), 2);
    }

    protected function findUntaggedControlLineOutliers(array $accountIds, string $endDt): array
    {
        if (empty($accountIds)) {
            return [];
        }
        $prefix = config('accounting.table_prefix', 'fincore_');

        return DB::table($prefix . 'journal_entry_lines as lines')
            ->join($prefix . 'journal_entries as entries', 'lines.journal_entry_id', '=', 'entries.id')
            ->where('entries.status', JvStatus::POSTED->value)
            ->whereIn('lines.account_id', $accountIds)
            ->whereNull('lines.partnerable_id')
            ->where('entries.date', '<=', $endDt)
            ->select('lines.id as line_id', 'entries.entry_number', 'entries.date', 'lines.type', 'lines.amount', 'lines.description')
            ->get()
            ->map(fn ($r) => (array) $r)
            ->all();
    }
}
