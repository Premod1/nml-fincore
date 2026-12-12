<?php

namespace Nml\FinCore\Tests\Unit;

use Nml\FinCore\Enums\AccountType;
use Nml\FinCore\Facades\FinCore;
use Nml\FinCore\Models\Account;
use Nml\FinCore\Models\FiscalYear;
use Nml\FinCore\Tests\TestCase;

class YearEndClosingVoucherTest extends TestCase
{
    public function test_year_end_closing_resets_nominal_accounts_and_builds_multi_currency_carry_forwards(): void
    {
        $bank = Account::create(['code' => '1100', 'name' => 'Bank', 'type' => AccountType::ASSET->value, 'subtype' => 'bank']);
        $ar = Account::create(['code' => '1200', 'name' => 'AR USD', 'type' => AccountType::ASSET->value, 'subtype' => 'receivable', 'currency' => 'USD']);
        $re = Account::create(['code' => '3100', 'name' => 'Retained Earnings', 'type' => AccountType::EQUITY->value, 'subtype' => 'equity']);
        $sales = Account::create(['code' => '4000', 'name' => 'Sales', 'type' => AccountType::REVENUE->value, 'subtype' => 'operating_revenue']);
        $exp = Account::create(['code' => '5100', 'name' => 'Rent Expense', 'type' => AccountType::EXPENSE->value, 'subtype' => 'operating_expense']);

        $fy = FiscalYear::create(['name' => 'FY2026', 'start_date' => '2026-01-01', 'end_date' => '2026-12-31', 'is_closed' => false]);

        // LKR sale 100k, expense 30k
        FinCore::createJournalEntry(['date' => '2026-06-10', 'lines' => [
            ['account_id' => $bank->id, 'type' => 'debit', 'amount' => 100000.00],
            ['account_id' => $sales->id, 'type' => 'credit', 'amount' => 100000.00],
        ]])->post();

        FinCore::createJournalEntry(['date' => '2026-06-15', 'lines' => [
            ['account_id' => $exp->id, 'type' => 'debit', 'amount' => 30000.00],
            ['account_id' => $bank->id, 'type' => 'credit', 'amount' => 30000.00],
        ]])->post();

        // USD foreign currency sale: 100 USD @ 300 = 30,000 LKR
        FinCore::createJournalEntry(['date' => '2026-07-01', 'currency' => 'USD', 'exchange_rate' => 300.0, 'lines' => [
            ['account_id' => $ar->id, 'type' => 'debit', 'fc_amount' => 100.00],
            ['account_id' => $sales->id, 'type' => 'credit', 'fc_amount' => 100.00],
        ]])->post();

        $res = FinCore::generateYearEndClosingAndOpeningVouchers($fy->id, $re->id, userId: 1);

        $this->assertNotNull($res['closing_entry']);
        $this->assertEquals('2027-01-01', $res['opening_date']);
        $this->assertTrue($res['fiscal_year']->is_closed);

        // Nominal accounts zeroed out; Retained Earnings = 100k (130k rev - 30k exp)
        $this->assertEquals(0.0, $sales->getCurrentBalance());
        $this->assertEquals(0.0, $exp->getCurrentBalance());
        $this->assertEquals(100000.00, $re->getCurrentBalance());

        // Multi-currency carry-forward preserves USD 100.00 on AR
        $usdCarry = collect($res['multi_currency_carry_forwards'])->firstWhere('currency', 'USD');
        $this->assertNotNull($usdCarry);
        $this->assertEquals(100.00, $usdCarry['fc_balance']);
        $this->assertEquals(30000.00, $usdCarry['functional_balance']);
    }
}
