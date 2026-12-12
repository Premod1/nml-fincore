<?php

namespace Nml\FinCore\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Nml\FinCore\Enums\JvStatus;
use Nml\FinCore\Enums\JvType;
use Nml\FinCore\Exceptions\AccountingException;
use Nml\FinCore\Models\JournalEntry;
use Nml\FinCore\Models\Tax;
use Nml\FinCore\Models\TaxExemption;
use Nml\FinCore\Models\WithholdingTaxCertificate;

class TaxEngine
{
    /**
     * Register a tax exemption certificate for a customer or vendor.
     */
    public function registerTaxExemption(array $data): TaxExemption
    {
        if (empty($data['certificate_number']) || empty($data['partnerable_type']) || empty($data['partnerable_id'])) {
            throw new AccountingException('certificate_number, partnerable_type, and partnerable_id are required.');
        }

        return TaxExemption::updateOrCreate(
            ['certificate_number' => $data['certificate_number']],
            [
                'partnerable_type' => $data['partnerable_type'],
                'partnerable_id'   => $data['partnerable_id'],
                'tax_id'           => $data['tax_id'] ?? null,
                'valid_from'       => Carbon::parse($data['valid_from'] ?? now())->toDateString(),
                'valid_to'         => !empty($data['valid_to']) ? Carbon::parse($data['valid_to'])->toDateString() : null,
                'reason'           => $data['reason'] ?? null,
                'is_active'        => $data['is_active'] ?? true,
            ]
        );
    }

    /**
     * Calculate multi-tier simple and compound (tax-on-tax) taxes while checking partner exemption certificates.
     *
     * @return array{
     *   base_amount: float,
     *   total_tax: float,
     *   grand_total: float,
     *   is_exempt: bool,
     *   lines: array<int, array<string, mixed>>
     * }
     */
    public function calculateCompoundTaxes(
        float $baseAmount,
        array $taxIds,
        ?string $partnerableType = null,
        ?int $partnerableId = null,
        ?string $asOfDate = null
    ): array {
        $dateStr = $asOfDate ? Carbon::parse($asOfDate)->toDateString() : now()->toDateString();

        $taxes = Tax::whereIn('id', $taxIds)
            ->where('is_active', true)
            ->orderBy('is_compound')
            ->orderBy('compound_order')
            ->orderBy('id')
            ->get();

        $runningTaxable = round($baseAmount, 2);
        $totalTax = 0.0;
        $lines = [];
        $allExempt = true;

        foreach ($taxes as $tax) {
            $exempt = $this->isPartnerExempt($partnerableType, $partnerableId, $tax->id, $dateStr);
            if ($exempt) {
                $lines[] = [
                    'tax_id'         => $tax->id,
                    'code'           => $tax->code,
                    'name'           => $tax->name,
                    'rate'           => (float) $tax->rate,
                    'is_compound'    => (bool) $tax->is_compound,
                    'taxable_amount' => $tax->is_compound ? $runningTaxable : round($baseAmount, 2),
                    'tax_amount'     => 0.00,
                    'account_id'     => $tax->account_id,
                    'exempt'         => true,
                ];
                continue;
            }

            $allExempt = false;
            $taxable = $tax->is_compound ? $runningTaxable : round($baseAmount, 2);
            $taxAmount = round($taxable * ((float) $tax->rate / 100.0), 2);

            $runningTaxable = round($runningTaxable + $taxAmount, 2);
            $totalTax = round($totalTax + $taxAmount, 2);

            $lines[] = [
                'tax_id'         => $tax->id,
                'code'           => $tax->code,
                'name'           => $tax->name,
                'rate'           => (float) $tax->rate,
                'is_compound'    => (bool) $tax->is_compound,
                'taxable_amount' => $taxable,
                'tax_amount'     => $taxAmount,
                'account_id'     => $tax->account_id,
                'exempt'         => false,
            ];
        }

        return [
            'base_amount' => round($baseAmount, 2),
            'total_tax'   => $totalTax,
            'grand_total' => round($baseAmount + $totalTax, 2),
            'is_exempt'   => $taxes->isNotEmpty() && $allExempt,
            'lines'       => $lines,
        ];
    }

    /**
     * Post a vendor payment with Withholding Tax (WHT) deducted at source and issue a WHT certificate.
     *
     * Entry:
     *   Dr Payable/Expense Account = Gross Amount
     *   Cr Bank/Cash Account       = Net Paid (Gross - WHT)
     *   Cr WHT Payable Account     = WHT Amount
     *
     * @return array{journal_entry: JournalEntry, certificate: WithholdingTaxCertificate, wht_amount: float, net_paid: float}
     */
    public function postVendorPaymentWithWht(array $data): array
    {
        $whtTax = Tax::findOrFail($data['wht_tax_id']);
        $gross = round((float) ($data['gross_amount'] ?? 0), 2);
        if ($gross <= 0) {
            throw new AccountingException('Gross payment amount must be greater than zero.');
        }

        $date = Carbon::parse($data['date'] ?? now())->toDateString();
        $partnerType = $data['partnerable_type'] ?? null;
        $partnerId = $data['partnerable_id'] ?? null;

        $exempt = $this->isPartnerExempt($partnerType, $partnerId, $whtTax->id, $date);
        $rate = $exempt ? 0.0 : (float) $whtTax->rate;
        $whtAmount = round($gross * ($rate / 100.0), 2);
        $netPaid = round($gross - $whtAmount, 2);

        return DB::transaction(function () use ($data, $whtTax, $gross, $rate, $whtAmount, $netPaid, $date, $partnerType, $partnerId) {
            $lines = [
                [
                    'account_id'       => $data['payable_account_id'],
                    'type'             => 'debit',
                    'amount'           => $gross,
                    'description'      => $data['description'] ?? 'Vendor settlement with WHT',
                    'partnerable_type' => $partnerType,
                    'partnerable_id'   => $partnerId,
                ],
                [
                    'account_id'  => $data['bank_account_id'],
                    'type'        => 'credit',
                    'amount'      => $netPaid,
                    'description' => 'Net payment after WHT deduction',
                ],
            ];

            if ($whtAmount > 0) {
                $lines[] = [
                    'account_id'       => $whtTax->account_id,
                    'type'             => 'credit',
                    'amount'           => $whtAmount,
                    'tax_id'           => null,
                    'description'      => "WHT ({$whtTax->name} @ {$rate}%) deducted at source",
                    'partnerable_type' => $partnerType,
                    'partnerable_id'   => $partnerId,
                ];
            }

            $entry = app(LedgerEngine::class)->createJournalEntry([
                'date'        => $date,
                'reference'   => $data['reference'] ?? null,
                'type'        => JvType::GENERAL->value,
                'description' => $data['description'] ?? "Vendor payment with WHT ({$whtTax->code})",
                'sbu_code'    => $data['sbu_code'] ?? null,
                'currency'    => $data['currency'] ?? config('accounting.currency', 'LKR'),
                'created_by'  => $data['created_by'] ?? null,
                'lines'       => $lines,
            ]);
            $entry->post();

            $certNumber = $data['certificate_number']
                ?? ('WHT-' . date('Y', strtotime($date)) . '-' . str_pad((string) (WithholdingTaxCertificate::count() + 1), 5, '0', STR_PAD_LEFT));

            $certificate = WithholdingTaxCertificate::create([
                'certificate_number' => $certNumber,
                'journal_entry_id'   => $entry->id,
                'tax_id'             => $whtTax->id,
                'partnerable_type'   => $partnerType,
                'partnerable_id'     => $partnerId,
                'payment_date'       => $date,
                'gross_amount'       => $gross,
                'wht_rate'           => $rate,
                'wht_amount'         => $whtAmount,
                'net_paid'           => $netPaid,
                'currency'           => $data['currency'] ?? config('accounting.currency', 'LKR'),
                'status'             => 'issued',
                'metadata'           => $data['metadata'] ?? null,
            ]);

            return [
                'journal_entry' => $entry->fresh(['lines']),
                'certificate'   => $certificate,
                'wht_amount'    => $whtAmount,
                'net_paid'      => $netPaid,
            ];
        });
    }

    /**
     * Post a Reverse Charge VAT/GST transaction (e.g., imported digital services):
     *   Dr Expense Account       = Net Amount
     *   Cr Payable/Bank Account  = Net Amount
     *   Dr Input VAT Receivable  = Tax Amount
     *   Cr Output VAT Payable    = Tax Amount
     */
    public function postReverseChargeEntry(array $data): JournalEntry
    {
        $tax = Tax::findOrFail($data['tax_id']);
        $inputVatAccountId = $data['input_vat_account_id'] ?? $tax->reverse_charge_account_id;
        $outputVatAccountId = $data['output_vat_account_id'] ?? $tax->account_id;

        if (!$inputVatAccountId || !$outputVatAccountId) {
            throw new AccountingException('Reverse charge requires both input_vat_account_id and output_vat_account_id.');
        }

        $netAmount = round((float) ($data['amount'] ?? 0), 2);
        if ($netAmount <= 0) {
            throw new AccountingException('Reverse charge base amount must be greater than zero.');
        }

        $taxAmount = round($netAmount * ((float) $tax->rate / 100.0), 2);
        $date = Carbon::parse($data['date'] ?? now())->toDateString();

        return DB::transaction(function () use ($data, $tax, $netAmount, $taxAmount, $inputVatAccountId, $outputVatAccountId, $date) {
            $entry = app(LedgerEngine::class)->createJournalEntry([
                'date'        => $date,
                'reference'   => $data['reference'] ?? null,
                'type'        => JvType::GENERAL->value,
                'description' => $data['description'] ?? "Reverse charge purchase ({$tax->name})",
                'sbu_code'    => $data['sbu_code'] ?? null,
                'created_by'  => $data['created_by'] ?? null,
                'lines'       => [
                    ['account_id' => $data['expense_account_id'], 'type' => 'debit', 'amount' => $netAmount, 'description' => $data['description'] ?? 'Reverse charge service'],
                    ['account_id' => $data['payable_account_id'], 'type' => 'credit', 'amount' => $netAmount, 'description' => 'Vendor payable (net of reverse charge)'],
                    ['account_id' => $inputVatAccountId, 'type' => 'debit', 'amount' => $taxAmount, 'description' => "Reverse charge Input VAT ({$tax->rate}%)"],
                    ['account_id' => $outputVatAccountId, 'type' => 'credit', 'amount' => $taxAmount, 'description' => "Reverse charge Output VAT ({$tax->rate}%)"],
                ],
            ]);
            $entry->post();

            return $entry->fresh(['lines']);
        });
    }

    /**
     * Generate a Tax Audit Summary Report for Output VAT, Input VAT, Net VAT Payable, and WHT.
     */
    public function getTaxAuditSummary(string $startDate, string $endDate, ?string $sbuCode = null): array
    {
        $prefix = config('accounting.table_prefix', 'fincore_');
        $start = Carbon::parse($startDate)->startOfDay()->format('Y-m-d H:i:s');
        $end = Carbon::parse($endDate)->endOfDay()->format('Y-m-d H:i:s');

        $taxes = Tax::all();
        $breakdown = [];
        $outputVatTotal = 0.0;
        $inputVatTotal = 0.0;
        $whtLedgerTotal = 0.0;

        foreach ($taxes as $tax) {
            $query = DB::table($prefix . 'journal_entry_lines as lines')
                ->join($prefix . 'journal_entries as entries', 'lines.journal_entry_id', '=', 'entries.id')
                ->where('entries.status', JvStatus::POSTED->value)
                ->where('lines.account_id', $tax->account_id)
                ->where('entries.date', '>=', $start)
                ->where('entries.date', '<=', $end);

            if ($sbuCode) {
                $query->where('entries.sbu_code', $sbuCode);
            }

            $totals = $query
                ->selectRaw("SUM(CASE WHEN lines.type = 'debit' THEN lines.amount ELSE 0 END) as total_debit")
                ->selectRaw("SUM(CASE WHEN lines.type = 'credit' THEN lines.amount ELSE 0 END) as total_credit")
                ->first();

            $debit = round((float) ($totals->total_debit ?? 0), 2);
            $credit = round((float) ($totals->total_credit ?? 0), 2);
            $net = $tax->tax_category === 'input_vat'
                ? round($debit - $credit, 2)
                : round($credit - $debit, 2);

            if ($tax->tax_category === 'output_vat' || $tax->tax_category === 'reverse_charge') {
                $outputVatTotal = round($outputVatTotal + $net, 2);
            } elseif ($tax->tax_category === 'input_vat') {
                $inputVatTotal = round($inputVatTotal + $net, 2);
            } elseif ($tax->tax_category === 'withholding') {
                $whtLedgerTotal = round($whtLedgerTotal + $net, 2);
            }

            $breakdown[] = [
                'tax_id'       => $tax->id,
                'code'         => $tax->code,
                'name'         => $tax->name,
                'category'     => $tax->tax_category,
                'rate'         => (float) $tax->rate,
                'total_debit'  => $debit,
                'total_credit' => $credit,
                'net_tax'      => $net,
            ];
        }

        $whtCerts = WithholdingTaxCertificate::whereDate('payment_date', '>=', Carbon::parse($startDate)->toDateString())
            ->whereDate('payment_date', '<=', Carbon::parse($endDate)->toDateString())
            ->where('status', '!=', 'void')
            ->get();

        return [
            'period' => [
                'start_date' => Carbon::parse($startDate)->toDateString(),
                'end_date'   => Carbon::parse($endDate)->toDateString(),
            ],
            'sbu_code'               => $sbuCode,
            'output_vat_total'       => $outputVatTotal,
            'input_vat_total'        => $inputVatTotal,
            'net_vat_payable'        => round($outputVatTotal - $inputVatTotal, 2),
            'wht_total_deducted'     => round((float) $whtCerts->sum('wht_amount'), 2),
            'wht_certificates_count' => $whtCerts->count(),
            'wht_ledger_balance'     => $whtLedgerTotal,
            'taxes'                  => $breakdown,
        ];
    }

    public function isPartnerExempt(?string $partnerableType, ?int $partnerableId, int $taxId, string $dateStr): bool
    {
        if (!$partnerableType || !$partnerableId) {
            return false;
        }

        return TaxExemption::where('partnerable_type', $partnerableType)
            ->where('partnerable_id', $partnerableId)
            ->where('is_active', true)
            ->where(function ($q) use ($taxId) {
                $q->whereNull('tax_id')->orWhere('tax_id', $taxId);
            })
            ->whereDate('valid_from', '<=', $dateStr)
            ->where(function ($q) use ($dateStr) {
                $q->whereNull('valid_to')->orWhereDate('valid_to', '>=', $dateStr);
            })
            ->exists();
    }
}
