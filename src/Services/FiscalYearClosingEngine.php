<?php

namespace Nml\FinCore\Services;

use Illuminate\Support\Facades\DB;
use Nml\FinCore\Enums\AccountType;
use Nml\FinCore\Enums\JvStatus;
use Nml\FinCore\Enums\JvType;
use Nml\FinCore\Exceptions\AccountingException;
use Nml\FinCore\Models\Account;
use Nml\FinCore\Models\FiscalYear;
use Nml\FinCore\Models\JournalEntry;

class FiscalYearClosingEngine
{
    /**
     * Close a fiscal year.
     * Resets Revenue and Expense balances for the year and transfers Net Profit/Loss to Retained Earnings.
     */
    public function closeFiscalYear(int $fiscalYearId, int $retainedEarningsAccountId, ?int $userId = null): ?JournalEntry
    {
        return DB::transaction(function () use ($fiscalYearId, $retainedEarningsAccountId, $userId) {
            $fiscalYear = FiscalYear::findOrFail($fiscalYearId);

            if ($fiscalYear->is_closed) {
                throw new AccountingException("Fiscal year '{$fiscalYear->name}' is already closed.");
            }

            // Ensure Retained Earnings account exists
            $retainedEarningsAccount = Account::findOrFail($retainedEarningsAccountId);

            $prefix = config('accounting.table_prefix', 'fincore_');

            // Retrieve all Revenue and Expense account net movements for this fiscal year
            $movements = DB::table($prefix . 'journal_entry_lines as lines')
                ->join($prefix . 'journal_entries as entries', 'lines.journal_entry_id', '=', 'entries.id')
                ->join($prefix . 'accounts as accounts', 'lines.account_id', '=', 'accounts.id')
                ->whereIn('accounts.type', [AccountType::REVENUE->value, AccountType::EXPENSE->value])
                ->where('entries.status', JvStatus::POSTED->value)
                ->where('entries.date', '>=', $fiscalYear->start_date->format('Y-m-d'))
                ->where('entries.date', '<=', $fiscalYear->end_date->format('Y-m-d'))
                ->select('lines.account_id', 'accounts.type', 'accounts.name')
                ->selectRaw("SUM(CASE WHEN lines.type = 'debit' THEN lines.amount ELSE 0 END) as total_debit")
                ->selectRaw("SUM(CASE WHEN lines.type = 'credit' THEN lines.amount ELSE 0 END) as total_credit")
                ->groupBy('lines.account_id', 'accounts.type', 'accounts.name')
                ->get();

            $closingLines = [];
            $totalClosingDebit = 0.0;
            $totalClosingCredit = 0.0;

            foreach ($movements as $mov) {
                $debits = (float) $mov->total_debit;
                $credits = (float) $mov->total_credit;
                $balance = 0.0;

                if ($mov->type === AccountType::REVENUE->value) {
                    // Revenue has normal Credit balance. Movement balance = Credits - Debits.
                    $balance = $credits - $debits;
                    if (abs($balance) > 0.005) {
                        if ($balance > 0) {
                            // To close positive Credit balance: Debit the account
                            $closingLines[] = [
                                'account_id'  => $mov->account_id,
                                'type'        => 'debit',
                                'amount'      => $balance,
                                'description' => "Close Revenue Account: {$mov->name}"
                            ];
                            $totalClosingDebit += $balance;
                        } else {
                            // Negative Credit balance: Credit the account
                            $closingLines[] = [
                                'account_id'  => $mov->account_id,
                                'type'        => 'credit',
                                'amount'      => abs($balance),
                                'description' => "Close Revenue Account (Negative Balance): {$mov->name}"
                            ];
                            $totalClosingCredit += abs($balance);
                        }
                    }
                } else {
                    // Expense has normal Debit balance. Movement balance = Debits - Credits.
                    $balance = $debits - $credits;
                    if (abs($balance) > 0.005) {
                        if ($balance > 0) {
                            // To close positive Debit balance: Credit the account
                            $closingLines[] = [
                                'account_id'  => $mov->account_id,
                                'type'        => 'credit',
                                'amount'      => $balance,
                                'description' => "Close Expense Account: {$mov->name}"
                            ];
                            $totalClosingCredit += $balance;
                        } else {
                            // Negative Debit balance: Debit the account
                            $closingLines[] = [
                                'account_id'  => $mov->account_id,
                                'type'        => 'debit',
                                'amount'      => abs($balance),
                                'description' => "Close Expense Account (Negative Balance): {$mov->name}"
                            ];
                            $totalClosingDebit += abs($balance);
                        }
                    }
                }
            }

            $entry = null;

            if (!empty($closingLines)) {
                // Determine net profit or loss to close to Retained Earnings
                $difference = $totalClosingDebit - $totalClosingCredit;

                if (abs($difference) > 0.005) {
                    if ($difference > 0) {
                        // Net Profit -> Credit Retained Earnings
                        $closingLines[] = [
                            'account_id'  => $retainedEarningsAccountId,
                            'type'        => 'credit',
                            'amount'      => abs($difference),
                            'description' => "Transfer Net Profit to Retained Earnings"
                        ];
                    } else {
                        // Net Loss -> Debit Retained Earnings
                        $closingLines[] = [
                            'account_id'  => $retainedEarningsAccountId,
                            'type'        => 'debit',
                            'amount'      => abs($difference),
                            'description' => "Transfer Net Loss to Retained Earnings"
                        ];
                    }
                }

                // Create the closing entry (last day of the fiscal year)
                $entry = (new LedgerEngine())->createJournalEntry([
                    'date'        => $fiscalYear->end_date->format('Y-m-d'),
                    'reference'   => 'YEC-' . $fiscalYear->name,
                    'type'        => JvType::CLOSING->value,
                    'description' => "Fiscal Year End Closing Entry for {$fiscalYear->name}",
                    'lines'       => $closingLines
                ]);

                // Post the entry by bypassing period lock for this specific closing transaction
                $entry->post(bypassPeriodLock: true, userId: $userId);
            }

            // Close the fiscal year and all associated periods
            $fiscalYear->update(['is_closed' => true]);
            $fiscalYear->periods()->update(['is_closed' => true]);

            return $entry;
        });
    }

    /**
     * Perform full year-end closing (zeroing nominal accounts to Retained Earnings / Income Summary)
     * and generate closing balance summary for Year N plus opening balance carry-forward voucher data
     * (including multi-currency balance carry-forwards) for Year N+1.
     */
    public function generateClosingAndOpeningVouchers(
        int $fiscalYearId,
        int $retainedEarningsAccountId,
        ?int $userId = null,
        bool $postOpeningVoucher = false
    ): array {
        return DB::transaction(function () use ($fiscalYearId, $retainedEarningsAccountId, $userId, $postOpeningVoucher) {
            $fiscalYear = FiscalYear::findOrFail($fiscalYearId);
            $closingEntry = $this->closeFiscalYear($fiscalYearId, $retainedEarningsAccountId, $userId);

            $prefix = config('accounting.table_prefix', 'fincore_');
            $endDate = $fiscalYear->end_date->format('Y-m-d');
            $nextStartDate = $fiscalYear->end_date->copy()->addDay()->format('Y-m-d');

            // Compute permanent (Asset, Liability, Equity) ending balances including multi-currency breakdown
            $permanentAccounts = Account::whereIn('type', [
                AccountType::ASSET->value,
                AccountType::LIABILITY->value,
                AccountType::EQUITY->value,
            ])->orderBy('code')->get()->keyBy('id');

            $rows = DB::table($prefix . 'journal_entry_lines as lines')
                ->join($prefix . 'journal_entries as entries', 'lines.journal_entry_id', '=', 'entries.id')
                ->whereIn('lines.account_id', $permanentAccounts->keys()->all())
                ->where('entries.status', JvStatus::POSTED->value)
                ->whereDate('entries.date', '<=', $endDate)
                ->select('lines.account_id', 'entries.currency')
                ->selectRaw("SUM(CASE WHEN lines.type = 'debit' THEN lines.amount ELSE 0 END) as debit")
                ->selectRaw("SUM(CASE WHEN lines.type = 'credit' THEN lines.amount ELSE 0 END) as credit")
                ->selectRaw("SUM(CASE WHEN lines.type = 'debit' THEN COALESCE(lines.fc_amount, lines.amount) ELSE 0 END) as fc_debit")
                ->selectRaw("SUM(CASE WHEN lines.type = 'credit' THEN COALESCE(lines.fc_amount, lines.amount) ELSE 0 END) as fc_credit")
                ->groupBy('lines.account_id', 'entries.currency')
                ->get();

            $carryForward = [];
            $multiCurrencyCarryForward = [];
            $openingLines = [];

            $byAccount = [];
            foreach ($rows as $row) {
                $acc = $permanentAccounts->get($row->account_id);
                if (!$acc) {
                    continue;
                }

                $net = round((float) $row->debit - (float) $row->credit, 2);
                $fcNet = round((float) $row->fc_debit - (float) $row->fc_credit, 2);

                if (abs($net) > 0.005) {
                    $multiCurrencyCarryForward[] = [
                        'account_id'         => $acc->id,
                        'account_code'       => $acc->code,
                        'account_name'       => $acc->name,
                        'currency'           => $row->currency,
                        'functional_balance' => $acc->hasNormalDebitBalance() ? $net : -$net,
                        'fc_balance'         => $acc->hasNormalDebitBalance() ? $fcNet : -$fcNet,
                    ];
                }

                $byAccount[$acc->id] = round(($byAccount[$acc->id] ?? 0.0) + $net, 2);
            }

            foreach ($byAccount as $accId => $netDebitMinusCredit) {
                if (abs($netDebitMinusCredit) <= 0.005) {
                    continue;
                }
                $acc = $permanentAccounts->get($accId);
                $type = $netDebitMinusCredit > 0 ? 'debit' : 'credit';
                $amt = abs($netDebitMinusCredit);

                $carryForward[] = [
                    'account_id'   => $acc->id,
                    'account_code' => $acc->code,
                    'account_name' => $acc->name,
                    'account_type' => $acc->type->value,
                    'side'         => $type,
                    'amount'       => $amt,
                ];

                $openingLines[] = [
                    'account_id'  => $acc->id,
                    'type'        => $type,
                    'amount'      => $amt,
                    'description' => "Opening Balance Carry-Forward from {$fiscalYear->name} - {$acc->name}",
                ];
            }

            $openingEntry = null;
            if ($postOpeningVoucher && !empty($openingLines)) {
                $openingEntry = (new LedgerEngine())->createJournalEntry([
                    'date'        => $nextStartDate,
                    'reference'   => 'OB-' . $fiscalYear->name . '-NEXT',
                    'type'        => JvType::GENERAL->value,
                    'description' => "Opening Balance Carry-Forward Voucher (from {$fiscalYear->name})",
                    'lines'       => $openingLines,
                ]);
                $openingEntry->post(bypassPeriodLock: true, userId: $userId);
            }

            return [
                'fiscal_year'                   => $fiscalYear->fresh(),
                'closing_entry'                 => $closingEntry,
                'opening_date'                  => $nextStartDate,
                'opening_entry'                 => $openingEntry,
                'carry_forward_balances'        => $carryForward,
                'multi_currency_carry_forwards' => $multiCurrencyCarryForward,
            ];
        });
    }
}
