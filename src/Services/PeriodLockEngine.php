<?php

namespace Nml\FinCore\Services;

use Nml\FinCore\Exceptions\AccountingException;
use Nml\FinCore\Models\FiscalPeriod;
use Nml\FinCore\Models\JournalEntry;
use Nml\FinCore\Models\SubLedgerPeriodLock;

class PeriodLockEngine
{
    public const VALID_SUB_LEDGERS = ['ar', 'ap', 'inventory', 'gl'];

    public function softCloseSubLedger(
        int $fiscalPeriodId,
        string $subLedger,
        ?int $userId = null,
        ?string $notes = null
    ): SubLedgerPeriodLock {
        $subLedger = $this->normalizeSubLedger($subLedger);
        FiscalPeriod::findOrFail($fiscalPeriodId);

        $lock = SubLedgerPeriodLock::updateOrCreate(
            ['fiscal_period_id' => $fiscalPeriodId, 'sub_ledger' => $subLedger],
            [
                'status'    => 'soft_closed',
                'locked_by' => $userId,
                'locked_at' => now(),
                'notes'     => $notes,
            ]
        );

        AuditLogService::log('sub_ledger_soft_closed', null, null, [
            'fiscal_period_id' => $fiscalPeriodId,
            'sub_ledger'       => $subLedger,
            'notes'            => $notes,
        ], $userId);

        return $lock;
    }

    public function hardCloseSubLedger(
        int $fiscalPeriodId,
        string $subLedger,
        ?int $userId = null,
        ?string $notes = null
    ): SubLedgerPeriodLock {
        $subLedger = $this->normalizeSubLedger($subLedger);
        FiscalPeriod::findOrFail($fiscalPeriodId);

        $lock = SubLedgerPeriodLock::updateOrCreate(
            ['fiscal_period_id' => $fiscalPeriodId, 'sub_ledger' => $subLedger],
            [
                'status'    => 'hard_closed',
                'locked_by' => $userId,
                'locked_at' => now(),
                'notes'     => $notes,
            ]
        );

        AuditLogService::log('sub_ledger_hard_closed', null, null, [
            'fiscal_period_id' => $fiscalPeriodId,
            'sub_ledger'       => $subLedger,
            'notes'            => $notes,
        ], $userId);

        return $lock;
    }

    public function reopenSubLedger(
        int $fiscalPeriodId,
        string $subLedger,
        string $reason,
        ?int $userId = null,
        bool $forceHardCloseReopen = false
    ): SubLedgerPeriodLock {
        $subLedger = $this->normalizeSubLedger($subLedger);
        $lock = SubLedgerPeriodLock::where('fiscal_period_id', $fiscalPeriodId)
            ->where('sub_ledger', $subLedger)
            ->firstOrFail();

        if ($lock->status === 'hard_closed' && !$forceHardCloseReopen) {
            throw new AccountingException("Sub-ledger '{$subLedger}' is hard-closed for period #{$fiscalPeriodId}. Elevated override is required to reopen.");
        }

        $oldStatus = $lock->status;
        $lock->update([
            'status'      => 'open',
            'reopened_by' => $userId,
            'reopened_at' => now(),
            'notes'       => $reason,
        ]);

        AuditLogService::log('sub_ledger_reopened', null, ['status' => $oldStatus], [
            'status' => 'open',
            'reason' => $reason,
        ], $userId);

        return $lock->fresh();
    }

    /**
     * Validate sub-ledger soft/hard close locks before posting a journal entry.
     *
     * @throws AccountingException
     */
    public function assertSubLedgerOpen(
        JournalEntry $entry,
        bool $allowSoftCloseOverride = false,
        ?int $userId = null
    ): void {
        if (!config('accounting.enforce_period_lock', true)) {
            return;
        }

        $subLedger = $entry->sub_ledger ? strtolower($entry->sub_ledger) : 'gl';

        $periodIds = FiscalPeriod::whereDate('start_date', '<=', $entry->date)
            ->whereDate('end_date', '>=', $entry->date)
            ->pluck('id');

        if ($periodIds->isEmpty()) {
            return;
        }

        $lock = SubLedgerPeriodLock::whereIn('fiscal_period_id', $periodIds)
            ->where('sub_ledger', $subLedger)
            ->whereIn('status', ['soft_closed', 'hard_closed'])
            ->first();

        if (!$lock) {
            return;
        }

        if ($lock->status === 'hard_closed') {
            throw new AccountingException(
                "Sub-ledger '{$subLedger}' is hard-closed for date " . $entry->date->format('Y-m-d') . '.'
            );
        }

        if (!$allowSoftCloseOverride) {
            throw new AccountingException(
                "Sub-ledger '{$subLedger}' is soft-closed for date " . $entry->date->format('Y-m-d') . '. Elevated override is required.'
            );
        }

        AuditLogService::log('sub_ledger_soft_close_override', $entry->id, null, [
            'sub_ledger'       => $subLedger,
            'fiscal_period_id' => $lock->fiscal_period_id,
        ], $userId);
    }

    protected function normalizeSubLedger(string $subLedger): string
    {
        $val = strtolower(trim($subLedger));
        if (!in_array($val, self::VALID_SUB_LEDGERS, true)) {
            throw new AccountingException("Invalid sub_ledger '{$subLedger}'. Expected one of: " . implode(', ', self::VALID_SUB_LEDGERS));
        }

        return $val;
    }
}
