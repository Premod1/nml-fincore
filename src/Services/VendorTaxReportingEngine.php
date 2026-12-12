<?php

namespace Nml\FinCore\Services;

use Illuminate\Support\Facades\DB;
use Nml\FinCore\Enums\JvStatus;
use Nml\FinCore\Models\Account;
use Nml\FinCore\Models\VendorTaxProfile;

class VendorTaxReportingEngine
{
    public function registerVendorTaxProfile(array $data): VendorTaxProfile
    {
        return VendorTaxProfile::updateOrCreate(
            [
                'partnerable_type' => $data['partnerable_type'],
                'partnerable_id'   => $data['partnerable_id'],
            ],
            [
                'vendor_name'         => $data['vendor_name'],
                'tin'                 => $data['tin'] ?? null,
                'classification'      => $data['classification'] ?? '1099-NEC',
                'w9_status'           => $data['w9_status'] ?? 'pending',
                'statutory_threshold' => (float) ($data['statutory_threshold'] ?? 600.00),
                'is_reportable'       => $data['is_reportable'] ?? true,
            ]
        );
    }

    /**
     * Aggregate annual reportable vendor payments (AP debits / settlements) exceeding statutory thresholds.
     */
    public function generate1099Report(int $taxYear, ?string $classification = null): array
    {
        $prefix = config('accounting.table_prefix', 'fincore_');
        $apCodes = (array) config('accounting.ap_account_codes', ['2000']);
        $apIds = Account::where(fn ($q) => $q->whereIn('code', $apCodes)->orWhere('subtype', 'payable'))->pluck('id')->all();

        $profilesQuery = VendorTaxProfile::where('is_reportable', true)
            ->where('classification', '!=', 'exempt');
        if ($classification !== null) {
            $profilesQuery->where('classification', $classification);
        }
        $profiles = $profilesQuery->get();

        $start = "{$taxYear}-01-01 00:00:00";
        $end = "{$taxYear}-12-31 23:59:59";

        $reportable = [];
        $belowThreshold = [];
        $totalReportable = 0.0;

        foreach ($profiles as $profile) {
            // Payments to vendor are recorded as DEBITS to AP (or DEBITS to Expense tagged with partnerable)
            $paid = (float) DB::table($prefix . 'journal_entry_lines as lines')
                ->join($prefix . 'journal_entries as entries', 'lines.journal_entry_id', '=', 'entries.id')
                ->where('entries.status', JvStatus::POSTED->value)
                ->where('lines.type', 'debit')
                ->where('lines.partnerable_type', $profile->partnerable_type)
                ->where('lines.partnerable_id', $profile->partnerable_id)
                ->where('entries.date', '>=', $start)
                ->where('entries.date', '<=', $end)
                ->when(!empty($apIds), fn ($q) => $q->whereIn('lines.account_id', $apIds))
                ->sum('lines.amount');

            $paid = round($paid, 2);
            $row = [
                'vendor_name'         => $profile->vendor_name,
                'tin'                 => $profile->tin,
                'classification'      => $profile->classification,
                'w9_status'           => $profile->w9_status,
                'statutory_threshold' => $profile->statutory_threshold,
                'total_paid'          => $paid,
                'meets_threshold'     => $paid >= $profile->statutory_threshold,
            ];

            if ($paid >= $profile->statutory_threshold) {
                $reportable[] = $row;
                $totalReportable = round($totalReportable + $paid, 2);
            } else {
                $belowThreshold[] = $row;
            }
        }

        return [
            'tax_year'          => $taxYear,
            'classification'    => $classification,
            'reportable_count'  => count($reportable),
            'total_reportable'  => $totalReportable,
            'reportable'        => $reportable,
            'below_threshold'   => $belowThreshold,
        ];
    }

    /**
     * Export 1099 electronic filing CSV file for reportable vendors.
     */
    public function export1099ElectronicFile(int $taxYear, ?string $classification = null): string
    {
        $report = $this->generate1099Report($taxYear, $classification);
        $lines = ['tax_year,form_type,vendor_name,tin,w9_status,reportable_amount'];

        foreach ($report['reportable'] as $row) {
            $lines[] = implode(',', [
                $taxYear,
                $row['classification'],
                '"' . str_replace('"', '""', $row['vendor_name']) . '"',
                $row['tin'] ?? '',
                $row['w9_status'],
                number_format($row['total_paid'], 2, '.', ''),
            ]);
        }

        return implode("\n", $lines);
    }
}
