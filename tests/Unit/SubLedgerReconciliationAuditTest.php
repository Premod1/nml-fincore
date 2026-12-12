<?php

namespace Nml\FinCore\Tests\Unit;

use Nml\FinCore\Enums\AccountType;
use Nml\FinCore\Facades\FinCore;
use Nml\FinCore\Models\Account;
use Nml\FinCore\Tests\TestCase;

class SubLedgerReconciliationAuditTest extends TestCase
{
    public function test_detects_ar_control_account_outlier_and_reconciles_ap(): void
    {
        $ar = Account::create(['code' => '1200', 'name' => 'AR', 'type' => AccountType::ASSET->value, 'subtype' => 'receivable']);
        $ap = Account::create(['code' => '2000', 'name' => 'AP', 'type' => AccountType::LIABILITY->value, 'subtype' => 'payable']);
        $sales = Account::create(['code' => '4000', 'name' => 'Sales', 'type' => AccountType::REVENUE->value, 'subtype' => 'operating_revenue']);
        $exp = Account::create(['code' => '5000', 'name' => 'Expense', 'type' => AccountType::EXPENSE->value, 'subtype' => 'operating_expense']);

        // Properly tagged AR entry (50,000)
        FinCore::createJournalEntry(['date' => '2026-06-05', 'lines' => [
            ['account_id' => $ar->id, 'type' => 'debit', 'amount' => 50000.00, 'partnerable_type' => 'App\\Models\\Customer', 'partnerable_id' => 1],
            ['account_id' => $sales->id, 'type' => 'credit', 'amount' => 50000.00],
        ]])->post();

        // Rogue untagged manual GL adjustment directly into AR control account (5,000) -> causes discrepancy!
        FinCore::createJournalEntry(['date' => '2026-06-10', 'lines' => [
            ['account_id' => $ar->id, 'type' => 'debit', 'amount' => 5000.00, 'description' => 'Manual rogue AR plug'],
            ['account_id' => $sales->id, 'type' => 'credit', 'amount' => 5000.00],
        ]])->post();

        // Properly tagged AP entry (30,000)
        FinCore::createJournalEntry(['date' => '2026-06-12', 'lines' => [
            ['account_id' => $exp->id, 'type' => 'debit', 'amount' => 30000.00],
            ['account_id' => $ap->id, 'type' => 'credit', 'amount' => 30000.00, 'partnerable_type' => 'App\\Models\\Vendor', 'partnerable_id' => 2],
        ]])->post();

        $audit = FinCore::runSubLedgerReconciliationAudit('2026-06-30');

        $this->assertFalse($audit['is_healthy']);
        $this->assertFalse($audit['accounts_receivable']['is_reconciled']);
        $this->assertEquals(55000.00, $audit['accounts_receivable']['gl_control_balance']);
        $this->assertEquals(50000.00, $audit['accounts_receivable']['sub_ledger_balance']);
        $this->assertEquals(5000.00, $audit['accounts_receivable']['discrepancy']);
        $this->assertCount(1, $audit['accounts_receivable']['outliers']);

        $this->assertTrue($audit['accounts_payable']['is_reconciled']);
        $this->assertEquals(0.00, $audit['accounts_payable']['discrepancy']);
    }
}
