<?php

namespace Nml\FinCore\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Nml\FinCore\Enums\JvType;
use Nml\FinCore\Exceptions\AccountingException;
use Nml\FinCore\Models\JournalEntry;

class PaymentTermsEngine
{
    /**
     * Calculate early payment cash discount (e.g. 2/10 Net 30) and post settlement entry.
     *
     * Receivable (Customer pays early):
     *   Dr Bank = Net Amount, Dr Cash Discount Allowed = Discount, Cr AR = Gross Invoice Amount
     * Payable (Company pays vendor early):
     *   Dr AP = Gross Bill Amount, Cr Bank = Net Amount, Cr Cash Discount Received = Discount
     */
    public function settleWithEarlyDiscount(array $data): array
    {
        $type = strtolower((string) ($data['settlement_type'] ?? 'receivable'));
        if (!in_array($type, ['receivable', 'payable'], true)) {
            throw new AccountingException("Invalid settlement_type '{$type}'. Expected 'receivable' or 'payable'.");
        }

        $grossAmount = round((float) ($data['gross_amount'] ?? 0), 2);
        if ($grossAmount <= 0) {
            throw new AccountingException('gross_amount must be greater than zero.');
        }

        $invoiceDate = Carbon::parse($data['invoice_date']);
        $settlementDate = Carbon::parse($data['settlement_date']);
        $discountDays = (int) ($data['discount_days'] ?? 10);
        $discountRate = (float) ($data['discount_rate'] ?? 2.0); // e.g. 2.0%

        $daysElapsed = $invoiceDate->diffInDays($settlementDate, false);
        $eligible = $daysElapsed >= 0 && $daysElapsed <= $discountDays;

        $discountAmount = $eligible ? round($grossAmount * ($discountRate / 100.0), 2) : 0.00;
        $netCash = round($grossAmount - $discountAmount, 2);

        return DB::transaction(function () use ($data, $type, $grossAmount, $discountRate, $discountAmount, $netCash, $eligible, $daysElapsed, $settlementDate) {
            $lines = [];
            $partnerType = $data['partnerable_type'] ?? null;
            $partnerId = $data['partnerable_id'] ?? null;

            if ($type === 'receivable') {
                $lines[] = ['account_id' => $data['bank_account_id'], 'type' => 'debit', 'amount' => $netCash, 'description' => 'Net customer receipt', 'cash_flow_tag' => 'customer_receipts'];
                if ($discountAmount > 0) {
                    $lines[] = ['account_id' => $data['discount_account_id'], 'type' => 'debit', 'amount' => $discountAmount, 'description' => 'Early payment cash discount allowed'];
                }
                $lines[] = ['account_id' => $data['control_account_id'], 'type' => 'credit', 'amount' => $grossAmount, 'description' => 'Settle AR invoice', 'partnerable_type' => $partnerType, 'partnerable_id' => $partnerId];
            } else {
                $lines[] = ['account_id' => $data['control_account_id'], 'type' => 'debit', 'amount' => $grossAmount, 'description' => 'Settle AP bill', 'partnerable_type' => $partnerType, 'partnerable_id' => $partnerId];
                $lines[] = ['account_id' => $data['bank_account_id'], 'type' => 'credit', 'amount' => $netCash, 'description' => 'Net vendor payment', 'cash_flow_tag' => 'supplier_payments'];
                if ($discountAmount > 0) {
                    $lines[] = ['account_id' => $data['discount_account_id'], 'type' => 'credit', 'amount' => $discountAmount, 'description' => 'Early payment cash discount received'];
                }
            }

            $entry = app(LedgerEngine::class)->createJournalEntry([
                'date'        => $settlementDate->toDateString(),
                'reference'   => $data['reference'] ?? 'DISC-SET',
                'type'        => JvType::GENERAL->value,
                'description' => $data['description'] ?? "Settlement with payment terms ({$type})",
                'sbu_code'    => $data['sbu_code'] ?? null,
                'created_by'  => $data['created_by'] ?? null,
                'lines'       => $lines,
            ]);
            $entry->post();

            return [
                'journal_entry'     => $entry->fresh(['lines']),
                'discount_eligible' => $eligible,
                'days_elapsed'      => $daysElapsed,
                'discount_amount'   => $discountAmount,
                'discount_lost'     => $eligible ? 0.00 : round($grossAmount * ($discountRate / 100.0), 2),
                'net_cash'          => $netCash,
            ];
        });
    }

    /**
     * Calculate and post late payment interest accrual on an overdue customer balance.
     *   Dr Accounts Receivable (or Interest Receivable)
     *   Cr Interest Income (Revenue)
     */
    public function accrueLatePaymentInterest(array $data): array
    {
        $overdueAmount = round((float) ($data['overdue_amount'] ?? 0), 2);
        $annualRate = (float) ($data['annual_interest_rate'] ?? 0);
        $dueDate = Carbon::parse($data['due_date']);
        $asOfDate = Carbon::parse($data['as_of_date'] ?? now());
        $dayCountBasis = (int) ($data['day_count_basis'] ?? 365);

        $overdueDays = max(0, (int) $dueDate->diffInDays($asOfDate, false));
        if ($overdueAmount <= 0 || $annualRate <= 0 || $overdueDays === 0) {
            return [
                'overdue_days'    => $overdueDays,
                'interest_amount' => 0.00,
                'journal_entry'   => null,
            ];
        }

        $interest = round($overdueAmount * ($annualRate / 100.0) * ($overdueDays / $dayCountBasis), 2);
        if ($interest <= 0) {
            return ['overdue_days' => $overdueDays, 'interest_amount' => 0.00, 'journal_entry' => null];
        }

        $entry = DB::transaction(function () use ($data, $asOfDate, $interest, $overdueDays, $annualRate) {
            $je = app(LedgerEngine::class)->createJournalEntry([
                'date'        => $asOfDate->toDateString(),
                'reference'   => $data['reference'] ?? 'LATE-INT',
                'type'        => JvType::ADJUSTMENT->value,
                'description' => $data['description'] ?? "Late payment interest ({$overdueDays} days @ {$annualRate}% p.a.)",
                'sbu_code'    => $data['sbu_code'] ?? null,
                'created_by'  => $data['created_by'] ?? null,
                'lines'       => [
                    [
                        'account_id'       => $data['receivable_account_id'],
                        'type'             => 'debit',
                        'amount'           => $interest,
                        'description'      => "Late interest charge ({$overdueDays} days overdue)",
                        'partnerable_type' => $data['partnerable_type'] ?? null,
                        'partnerable_id'   => $data['partnerable_id'] ?? null,
                    ],
                    [
                        'account_id'  => $data['interest_income_account_id'],
                        'type'        => 'credit',
                        'amount'      => $interest,
                        'description' => 'Late payment interest income',
                    ],
                ],
            ]);
            $je->post();

            return $je->fresh(['lines']);
        });

        return [
            'overdue_days'    => $overdueDays,
            'interest_amount' => $interest,
            'journal_entry'   => $entry,
        ];
    }
}
