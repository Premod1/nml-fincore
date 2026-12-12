<?php

namespace Nml\FinCore\Tests\Unit;

use Nml\FinCore\Enums\AccountType;
use Nml\FinCore\Facades\FinCore;
use Nml\FinCore\Models\Account;
use Nml\FinCore\Tests\TestCase;

class RealizedForexTest extends TestCase
{
    protected Account $bank;
    protected Account $ar;
    protected Account $ap;
    protected Account $fxGain;
    protected Account $fxLoss;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bank = Account::create(['code' => '1100', 'name' => 'Bank', 'type' => AccountType::ASSET->value, 'subtype' => 'bank']);
        $this->ar = Account::create(['code' => '1200', 'name' => 'Accounts Receivable', 'type' => AccountType::ASSET->value, 'subtype' => 'receivable']);
        $this->ap = Account::create(['code' => '2000', 'name' => 'Accounts Payable', 'type' => AccountType::LIABILITY->value, 'subtype' => 'payable']);
        $this->fxGain = Account::create(['code' => '4910', 'name' => 'Realized FX Gain', 'type' => AccountType::REVENUE->value, 'subtype' => 'other_income']);
        $this->fxLoss = Account::create(['code' => '6910', 'name' => 'Realized FX Loss', 'type' => AccountType::EXPENSE->value, 'subtype' => 'other_expense']);
    }

    public function test_receivable_settlement_realized_gain(): void
    {
        // USD 1,000 billed @ 300 = 300,000 LKR; settled @ 315 = 315,000 LKR -> Realized Gain = +15,000 LKR
        $res = FinCore::settleForeignCurrencyPayment([
            'settlement_type'    => 'receivable',
            'date'               => '2026-06-15',
            'currency'           => 'USD',
            'fc_amount'          => 1000.00,
            'billing_rate'       => 300.00,
            'settlement_rate'    => 315.00,
            'control_account_id' => $this->ar->id,
            'bank_account_id'    => $this->bank->id,
            'gain_account_id'    => $this->fxGain->id,
            'loss_account_id'    => $this->fxLoss->id,
        ]);

        $this->assertTrue($res['is_gain']);
        $this->assertEquals(15000.00, $res['realized_gain_loss']);
        $this->assertEquals(315000.00, $res['journal_entry']->getDebitSum());
        $this->assertEquals(315000.00, $res['journal_entry']->getCreditSum());
        $this->assertEquals(15000.00, $this->fxGain->getCurrentBalance());
    }

    public function test_payable_settlement_realized_loss(): void
    {
        // USD 1,000 billed @ 300 = 300,000 LKR; paid @ 310 = 310,000 LKR -> Realized Loss = -10,000 LKR
        $res = FinCore::settleForeignCurrencyPayment([
            'settlement_type'    => 'payable',
            'date'               => '2026-06-20',
            'currency'           => 'USD',
            'fc_amount'          => 1000.00,
            'billing_rate'       => 300.00,
            'settlement_rate'    => 310.00,
            'control_account_id' => $this->ap->id,
            'bank_account_id'    => $this->bank->id,
            'gain_account_id'    => $this->fxGain->id,
            'loss_account_id'    => $this->fxLoss->id,
        ]);

        $this->assertFalse($res['is_gain']);
        $this->assertEquals(-10000.00, $res['realized_gain_loss']);
        $this->assertEquals(310000.00, $res['journal_entry']->getDebitSum());
        $this->assertEquals(10000.00, $this->fxLoss->getCurrentBalance());
    }
}
