<?php

namespace Nml\FinCore\Tests\Unit;

use Nml\FinCore\Enums\AccountType;
use Nml\FinCore\Facades\FinCore;
use Nml\FinCore\Models\Account;
use Nml\FinCore\Tests\TestCase;

class PaymentTermsTest extends TestCase
{
    public function test_early_payment_discount_earned_lost_and_late_interest_accrual(): void
    {
        $bank = Account::create(['code' => '1100', 'name' => 'Bank', 'type' => AccountType::ASSET->value, 'subtype' => 'bank']);
        $ar = Account::create(['code' => '1200', 'name' => 'AR', 'type' => AccountType::ASSET->value, 'subtype' => 'receivable']);
        $ap = Account::create(['code' => '2000', 'name' => 'AP', 'type' => AccountType::LIABILITY->value, 'subtype' => 'payable']);
        $discAllowed = Account::create(['code' => '5900', 'name' => 'Cash Discount Allowed', 'type' => AccountType::EXPENSE->value, 'subtype' => 'operating_expense']);
        $discReceived = Account::create(['code' => '4920', 'name' => 'Cash Discount Received', 'type' => AccountType::REVENUE->value, 'subtype' => 'other_income']);
        $interestInc = Account::create(['code' => '4930', 'name' => 'Late Interest Income', 'type' => AccountType::REVENUE->value, 'subtype' => 'other_income']);

        // 2/10 Net 30: Paid on day 7 -> 2% discount earned (2,000 on 100,000)
        $arEarly = FinCore::settleWithEarlyDiscount([
            'settlement_type'     => 'receivable',
            'gross_amount'        => 100000.00,
            'invoice_date'        => '2026-06-01',
            'settlement_date'     => '2026-06-08',
            'discount_days'       => 10,
            'discount_rate'       => 2.0,
            'control_account_id'  => $ar->id,
            'bank_account_id'     => $bank->id,
            'discount_account_id' => $discAllowed->id,
        ]);

        $this->assertTrue($arEarly['discount_eligible']);
        $this->assertEquals(2000.00, $arEarly['discount_amount']);
        $this->assertEquals(98000.00, $arEarly['net_cash']);
        $this->assertEquals(2000.00, $discAllowed->getCurrentBalance());

        // Paid on day 15 -> discount lost (0 discount, 1,000 lost on 50,000)
        $apLate = FinCore::settleWithEarlyDiscount([
            'settlement_type'     => 'payable',
            'gross_amount'        => 50000.00,
            'invoice_date'        => '2026-06-01',
            'settlement_date'     => '2026-06-16',
            'discount_days'       => 10,
            'discount_rate'       => 2.0,
            'control_account_id'  => $ap->id,
            'bank_account_id'     => $bank->id,
            'discount_account_id' => $discReceived->id,
        ]);

        $this->assertFalse($apLate['discount_eligible']);
        $this->assertEquals(0.00, $apLate['discount_amount']);
        $this->assertEquals(1000.00, $apLate['discount_lost']);

        // Late interest: 100,000 overdue 30 days @ 12% p.a. (360-day basis) = 1,000.00
        $late = FinCore::accrueLatePaymentInterest([
            'overdue_amount'             => 100000.00,
            'annual_interest_rate'       => 12.0,
            'due_date'                   => '2026-05-01',
            'as_of_date'                 => '2026-05-31',
            'day_count_basis'            => 360,
            'receivable_account_id'      => $ar->id,
            'interest_income_account_id' => $interestInc->id,
        ]);

        $this->assertEquals(30, $late['overdue_days']);
        $this->assertEquals(1000.00, $late['interest_amount']);
        $this->assertEquals(1000.00, $interestInc->getCurrentBalance());
    }
}
