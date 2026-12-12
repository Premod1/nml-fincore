<?php

namespace Nml\FinCore\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @method static \Nml\FinCore\Models\JournalEntry createJournalEntry(array $data)
 * @method static array getGeneralLedger(?int $accountId = null, ?string $startDate = null, ?string $endDate = null, ?string $sbuCode = null, ?int $perPage = null, ?int $page = null)
 * @method static array getTrialBalance(?string $startDate = null, ?string $endDate = null, ?string $sbuCode = null)
 * @method static array getBalanceSheet(string $date, ?string $sbuCode = null)
 * @method static array getIncomeStatement(string $startDate, string $endDate, ?string $sbuCode = null)
 * @method static array getCashFlowStatement(string $startDate, string $endDate, ?string $sbuCode = null)
 * @method static float calculateMonthlyDepreciation(\Nml\FinCore\Models\FixedAsset $asset, string $date, ?float $unitsProduced = null)
 * @method static \Nml\FinCore\Models\JournalEntry|null postDepreciationForAsset(int $assetId, string $date, ?float $unitsProduced = null)
 * @method static array postDepreciationForAllActiveAssets(string $date)
 * @method static \Nml\FinCore\Models\Budget setMonthlyBudget(int $accountId, int $year, int $month, float $amount, ?string $sbuCode = null)
 * @method static array getBudgetVarianceReport(int $year, int $month, ?string $sbuCode = null)
 * @method static \Nml\FinCore\Models\BankReconciliation createReconciliation(int $accountId, string $statementDate, float $openingBalance, float $closingBalance)
 * @method static \Illuminate\Support\Collection getUnreconciledLines(int $accountId, string $endDate)
 * @method static array autoMatchStatementTransactions(int $reconciliationId, array $statementTransactions)
 * @method static \Nml\FinCore\Models\JournalEntryLine manuallyClearLine(int $reconciliationId, int $lineId, string $clearedAt)
 * @method static \Nml\FinCore\Models\JournalEntryLine unclearLine(int $lineId)
 * @method static \Nml\FinCore\Models\BankReconciliation finalizeReconciliation(int $reconciliationId)
 * @method static array getReceivablesAgeingReport(string $asOfDate, ?array $accountIds = null)
 * @method static array getPayablesAgeingReport(string $asOfDate, ?array $accountIds = null)
 * @method static \Nml\FinCore\Models\JournalEntry|null closeFiscalYear(int $fiscalYearId, int $retainedEarningsAccountId, ?int $userId = null)
 * @method static \Illuminate\Support\Collection getAuditHistory(int $journalEntryId)
 * @method static array calculateForexRevaluation(string $asOfDate, array $closingRates, ?string $sbuCode = null, ?array $accountIds = null)
 * @method static array revalueForexBalances(string $asOfDate, array $closingRates, bool $autoReverse = true, ?string $reversalDate = null, ?string $sbuCode = null, ?array $accountIds = null, ?int $gainAccountId = null, ?int $lossAccountId = null, ?int $userId = null)
 * @method static \Nml\FinCore\Models\JournalEntry reverseForexRevaluationEntry(\Nml\FinCore\Models\JournalEntry|int $entry, ?string $reversalDate = null, ?int $userId = null)
 * @method static \Nml\FinCore\Models\RecurringJournalEntry createRecurringEntry(array $data)
 * @method static \Nml\FinCore\Models\RecurringJournalEntry updateRecurringEntry(\Nml\FinCore\Models\RecurringJournalEntry|int $entry, array $data)
 * @method static array processDueRecurringEntries(?string $asOfDate = null, ?int $userId = null)
 * @method static \Nml\FinCore\Models\JournalEntry|null processRecurringEntry(\Nml\FinCore\Models\RecurringJournalEntry|int $recurringEntry, ?string $runDate = null, bool $force = false, ?int $userId = null)
 * @method static void setRoleChecker(?\Closure $checker)
 * @method static \Nml\FinCore\Models\JournalEntry submitForApproval(\Nml\FinCore\Models\JournalEntry|int $entry, ?int $userId = null)
 * @method static \Nml\FinCore\Models\JournalEntry approveJournalEntry(\Nml\FinCore\Models\JournalEntry|int $entry, int|string $approverId, ?string $comment = null, ?string $role = null)
 * @method static \Nml\FinCore\Models\JournalEntry rejectJournalEntry(\Nml\FinCore\Models\JournalEntry|int $entry, int|string $approverId, string $reason, ?string $role = null)
 * @method static bool canApproveJournalEntry(\Nml\FinCore\Models\JournalEntry|int $entry, int|string $userId, ?string $role = null)
 * @method static \Illuminate\Support\Collection getPendingApprovals(int|string|null $userId = null, ?string $role = null)
 * @method static \Illuminate\Support\Collection getApprovalHistory(\Nml\FinCore\Models\JournalEntry|int $entry)
 * @method static \Nml\FinCore\Models\RecognitionSchedule createRecognitionSchedule(array $data)
 * @method static array processDueRecognitions(?string $asOfDate = null, ?int $userId = null, ?int $scheduleId = null)
 * @method static \Nml\FinCore\Models\RecognitionScheduleLine completeRecognitionMilestone(\Nml\FinCore\Models\RecognitionScheduleLine|int $line, ?string $completionDate = null, bool $autoPost = true, ?int $userId = null)
 * @method static \Nml\FinCore\Models\RecognitionSchedule modifyRecognitionSchedule(\Nml\FinCore\Models\RecognitionSchedule|int $schedule, array $changes, ?string $effectiveDate = null)
 * @method static array terminateRecognitionSchedule(\Nml\FinCore\Models\RecognitionSchedule|int $schedule, string $terminationDate, string $reason, bool $accelerateRemaining = false, ?int $refundAccountId = null, ?int $userId = null)
 * @method static array getRecognitionWaterfall(string $startDate, string $endDate, ?string $type = null, ?string $sbuCode = null)
 * @method static \Nml\FinCore\Models\AccountingSegment createSegment(array $data)
 * @method static array getSegmentIncomeStatement(string $startDate, string $endDate, array $segments = [], ?string $sbuCode = null)
 * @method static array getSegmentBreakdownReport(string $dimension, string $startDate, string $endDate, ?string $sbuCode = null)
 * @method static \Nml\FinCore\Models\SegmentBudget setSegmentBudget(int $accountId, string $dimension, string $segmentCode, int $year, int $month, float $amount, ?string $sbuCode = null)
 * @method static array getCostCenterVarianceReport(int $year, int $month, ?string $segmentCode = null, string $dimension = 'cost_center', ?string $sbuCode = null)
 * @method static \Nml\FinCore\Models\LegalEntity createLegalEntity(array $data)
 * @method static \Nml\FinCore\Models\IntercompanyTransaction recordIntercompanyTransaction(array $data)
 * @method static array getConsolidatedIncomeStatement(array $entityCodes, string $startDate, string $endDate, string $reportingCurrency = 'LKR', array $exchangeRates = [], bool $eliminateIntercompany = true)
 * @method static array getConsolidatedBalanceSheet(array $entityCodes, string $asOfDate, string $reportingCurrency = 'LKR', array $exchangeRates = [], bool $eliminateIntercompany = true)
 * @method static \Nml\FinCore\Models\TaxExemption registerTaxExemption(array $data)
 * @method static array calculateCompoundTaxes(float $baseAmount, array $taxIds, ?string $partnerableType = null, ?int $partnerableId = null, ?string $asOfDate = null)
 * @method static array postVendorPaymentWithWht(array $data)
 * @method static \Nml\FinCore\Models\JournalEntry postReverseChargeEntry(array $data)
 * @method static array getTaxAuditSummary(string $startDate, string $endDate, ?string $sbuCode = null)
 * @method static array parseBankStatement(string $content, string $format)
 * @method static array importBankStatement(int $accountId, string $content, string $format, ?int $reconciliationId = null)
 * @method static array disposeFixedAsset(int $assetId, string $disposalDate, float $proceeds, int $proceedsAccountId, int $gainLossAccountId, ?string $notes = null)
 * @method static array writeOffFixedAsset(int $assetId, string $date, int $lossAccountId, ?float $writeOffAmount = null, ?string $reason = null)
 * @method static array revalueFixedAsset(int $assetId, string $date, float $fairValue, int $revaluationSurplusAccountId, ?int $revaluationLossAccountId = null)
 * @method static array getDirectCashFlowStatement(string $startDate, string $endDate, ?string $sbuCode = null)
 * @method static \Nml\FinCore\Models\CreditDebitNote issueCreditNote(array $data)
 * @method static \Nml\FinCore\Models\CreditDebitNote issueDebitNote(array $data)
 * @method static \Nml\FinCore\Models\CreditDebitNoteAllocation allocateCreditDebitNote(int $noteId, int $targetJournalEntryLineId, float $amount, ?string $notes = null)
 * @method static array settleForeignCurrencyPayment(array $data)
 * 
 * @see \Nml\FinCore\Services\LedgerEngine
 */
class FinCore extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return 'fincore';
    }
}
