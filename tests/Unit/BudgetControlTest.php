<?php

namespace Nml\FinCore\Tests\Unit;

use Nml\FinCore\Enums\AccountType;
use Nml\FinCore\Exceptions\AccountingException;
use Nml\FinCore\Facades\FinCore;
use Nml\FinCore\Models\Account;
use Nml\FinCore\Tests\TestCase;

class BudgetControlTest extends TestCase
{
    public function test_budget_policies_commitments_transfers_and_roll_forward(): void
    {
        $bank = Account::create(['code' => '1100', 'name' => 'Bank', 'type' => AccountType::ASSET->value, 'subtype' => 'bank']);
        $mkt = Account::create(['code' => '5100', 'name' => 'Marketing', 'type' => AccountType::EXPENSE->value, 'subtype' => 'operating_expense']);
        $travel = Account::create(['code' => '5200', 'name' => 'Travel', 'type' => AccountType::EXPENSE->value, 'subtype' => 'operating_expense']);

        FinCore::setMonthlyBudget($mkt->id, 2026, 6, 100000.00);
        FinCore::setMonthlyBudget($travel->id, 2026, 6, 40000.00);

        // Actual spend 30,000 + Commitment 50,000 -> Available = 20,000
        FinCore::createJournalEntry([
            'date'  => '2026-06-05',
            'lines' => [
                ['account_id' => $mkt->id, 'type' => 'debit', 'amount' => 30000.00],
                ['account_id' => $bank->id, 'type' => 'credit', 'amount' => 30000.00],
            ],
        ])->post();

        $commitment = FinCore::createBudgetCommitment([
            'account_id'  => $mkt->id,
            'year'        => 2026,
            'month'       => 6,
            'amount'      => 50000.00,
            'description' => 'PO-2026-01 Ad Agency',
        ]);

        // WARN policy allows 25,000 with warning
        $warn = FinCore::checkBudgetAvailability($mkt->id, 2026, 6, 25000.00, null, null, 'WARN');
        $this->assertTrue($warn['allowed']);
        $this->assertTrue($warn['would_exceed']);
        $this->assertEquals(5000.00, $warn['overrun_amount']);
        $this->assertNotNull($warn['warning']);

        // ALLOW_WITH_JUSTIFICATION fails without justification, succeeds with one
        try {
            FinCore::checkBudgetAvailability($mkt->id, 2026, 6, 25000.00, null, null, 'ALLOW_WITH_JUSTIFICATION');
            $this->fail('Expected AccountingException without justification.');
        } catch (AccountingException $e) {
            $this->assertStringContainsString('justification', strtolower($e->getMessage()));
        }

        $justified = FinCore::checkBudgetAvailability($mkt->id, 2026, 6, 25000.00, null, 'CFO approved launch push', 'ALLOW_WITH_JUSTIFICATION');
        $this->assertTrue($justified['allowed']);

        // HARD_BLOCK blocks overrun
        try {
            FinCore::checkBudgetAvailability($mkt->id, 2026, 6, 25000.00, null, null, 'HARD_BLOCK');
            $this->fail('Expected AccountingException on HARD_BLOCK.');
        } catch (AccountingException $e) {
            $this->assertStringContainsString('HARD_BLOCK', $e->getMessage());
        }

        // Release commitment -> available jumps back to 70,000
        FinCore::releaseBudgetCommitment($commitment->id, 'released');
        $afterRelease = FinCore::checkBudgetAvailability($mkt->id, 2026, 6, 25000.00, null, null, 'HARD_BLOCK');
        $this->assertFalse($afterRelease['would_exceed']);

        // Transfer 20,000 from Travel -> Marketing
        $transfer = FinCore::transferBudget($travel->id, $mkt->id, 2026, 6, 20000.00);
        $this->assertEquals(20000.00, $transfer['from_budget']->amount);
        $this->assertEquals(120000.00, $transfer['to_budget']->amount);

        // Roll forward unused Travel budget (20,000) to July 2026
        $roll = FinCore::rollForwardUnusedBudget($travel->id, 2026, 6, 2026, 7);
        $this->assertEquals(20000.00, $roll['rolled_forward']);
        $this->assertEquals(20000.00, $roll['target_budget']->amount);
    }
}
