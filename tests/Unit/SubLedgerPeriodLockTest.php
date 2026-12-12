<?php

namespace Nml\FinCore\Tests\Unit;

use Nml\FinCore\Enums\AccountType;
use Nml\FinCore\Exceptions\AccountingException;
use Nml\FinCore\Facades\FinCore;
use Nml\FinCore\Models\Account;
use Nml\FinCore\Models\AuditLog;
use Nml\FinCore\Models\FiscalPeriod;
use Nml\FinCore\Models\FiscalYear;
use Nml\FinCore\Tests\TestCase;

class SubLedgerPeriodLockTest extends TestCase
{
    public function test_independent_sub_ledger_soft_close_override_hard_close_and_reopen_audit(): void
    {
        $bank = Account::create(['code' => '1100', 'name' => 'Bank', 'type' => AccountType::ASSET->value, 'subtype' => 'bank']);
        $ar = Account::create(['code' => '1200', 'name' => 'AR', 'type' => AccountType::ASSET->value, 'subtype' => 'receivable']);
        $ap = Account::create(['code' => '2000', 'name' => 'AP', 'type' => AccountType::LIABILITY->value, 'subtype' => 'payable']);

        $fy = FiscalYear::create(['name' => 'FY 2026', 'start_date' => '2026-01-01', 'end_date' => '2026-12-31', 'is_closed' => false]);
        $period = FiscalPeriod::create(['fiscal_year_id' => $fy->id, 'name' => 'May 2026', 'start_date' => '2026-05-01', 'end_date' => '2026-05-31', 'is_closed' => false]);

        // Soft-close AP only; AR must remain open!
        FinCore::softCloseSubLedger($period->id, 'ap', userId: 1, notes: 'AP month-end cutoff');

        // AR entry posts normally
        $arEntry = FinCore::createJournalEntry([
            'date'       => '2026-05-15',
            'sub_ledger' => 'ar',
            'lines'      => [
                ['account_id' => $bank->id, 'type' => 'debit', 'amount' => 10000.00],
                ['account_id' => $ar->id, 'type' => 'credit', 'amount' => 10000.00],
            ],
        ]);
        $arEntry->post();
        $this->assertEquals('posted', $arEntry->fresh()->status->value);

        // AP entry without override must throw
        $apEntry = FinCore::createJournalEntry([
            'date'       => '2026-05-15',
            'sub_ledger' => 'ap',
            'lines'      => [
                ['account_id' => $ap->id, 'type' => 'debit', 'amount' => 5000.00],
                ['account_id' => $bank->id, 'type' => 'credit', 'amount' => 5000.00],
            ],
        ]);

        try {
            $apEntry->post();
            $this->fail('Expected AccountingException for soft-closed AP sub-ledger.');
        } catch (AccountingException $e) {
            $this->assertStringContainsString('soft-closed', strtolower($e->getMessage()));
        }

        // Elevated override succeeds and writes an audit log
        $apEntry->post(bypassPeriodLock: true, userId: 99);
        $this->assertEquals('posted', $apEntry->fresh()->status->value);
        $this->assertTrue(AuditLog::where('action', 'sub_ledger_soft_close_override')->exists());

        // Hard-close AP -> cannot post even with bypass, and cannot reopen without force
        FinCore::hardCloseSubLedger($period->id, 'ap', userId: 1);

        $apHard = FinCore::createJournalEntry([
            'date'       => '2026-05-20',
            'sub_ledger' => 'ap',
            'lines'      => [
                ['account_id' => $ap->id, 'type' => 'debit', 'amount' => 1000.00],
                ['account_id' => $bank->id, 'type' => 'credit', 'amount' => 1000.00],
            ],
        ]);

        try {
            $apHard->post(bypassPeriodLock: true);
            $this->fail('Expected AccountingException for hard-closed AP sub-ledger.');
        } catch (AccountingException $e) {
            $this->assertStringContainsString('hard-closed', strtolower($e->getMessage()));
        }

        // Reopen with force and audit trail
        $reopened = FinCore::reopenSubLedger($period->id, 'ap', 'External auditor adjustment', userId: 1, forceHardCloseReopen: true);
        $this->assertEquals('open', $reopened->status);
        $this->assertTrue(AuditLog::where('action', 'sub_ledger_reopened')->exists());
    }
}
