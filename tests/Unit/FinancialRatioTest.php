<?php

namespace Nml\FinCore\Tests\Unit;

use Nml\FinCore\Enums\AccountType;
use Nml\FinCore\Facades\FinCore;
use Nml\FinCore\Models\Account;
use Nml\FinCore\Tests\TestCase;

class FinancialRatioTest extends TestCase
{
    public function test_liquidity_solvency_profitability_and_efficiency_ratios(): void
    {
        $cash = Account::create(['code' => '1100', 'name' => 'Bank', 'type' => AccountType::ASSET->value, 'subtype' => 'bank']);
        $ar = Account::create(['code' => '1200', 'name' => 'AR', 'type' => AccountType::ASSET->value, 'subtype' => 'receivable']);
        $inv = Account::create(['code' => '1300', 'name' => 'Inventory', 'type' => AccountType::ASSET->value, 'subtype' => 'inventory']);
        $ap = Account::create(['code' => '2000', 'name' => 'AP', 'type' => AccountType::LIABILITY->value, 'subtype' => 'payable']);
        $equity = Account::create(['code' => '3000', 'name' => 'Share Capital', 'type' => AccountType::EQUITY->value, 'subtype' => 'equity']);
        $sales = Account::create(['code' => '4000', 'name' => 'Sales Revenue', 'type' => AccountType::REVENUE->value, 'subtype' => 'operating_revenue']);
        $cogs = Account::create(['code' => '5000', 'name' => 'Cost of Goods Sold', 'type' => AccountType::EXPENSE->value, 'subtype' => 'cogs']);
        $intExp = Account::create(['code' => '6100', 'name' => 'Interest Expense', 'type' => AccountType::EXPENSE->value, 'subtype' => 'interest']);

        // Equity injection 200k cash
        FinCore::createJournalEntry(['date' => '2026-01-01', 'lines' => [
            ['account_id' => $cash->id, 'type' => 'debit', 'amount' => 200000.00],
            ['account_id' => $equity->id, 'type' => 'credit', 'amount' => 200000.00],
        ]])->post();

        // Buy 100k inventory on AP
        FinCore::createJournalEntry(['date' => '2026-01-05', 'lines' => [
            ['account_id' => $inv->id, 'type' => 'debit', 'amount' => 100000.00],
            ['account_id' => $ap->id, 'type' => 'credit', 'amount' => 100000.00],
        ]])->post();

        // Credit sale 200k (AR), COGS 80k (Inventory), Interest 20k (Cash)
        FinCore::createJournalEntry(['date' => '2026-01-15', 'lines' => [
            ['account_id' => $ar->id, 'type' => 'debit', 'amount' => 200000.00],
            ['account_id' => $sales->id, 'type' => 'credit', 'amount' => 200000.00],
        ]])->post();

        FinCore::createJournalEntry(['date' => '2026-01-15', 'lines' => [
            ['account_id' => $cogs->id, 'type' => 'debit', 'amount' => 80000.00],
            ['account_id' => $inv->id, 'type' => 'credit', 'amount' => 80000.00],
        ]])->post();

        FinCore::createJournalEntry(['date' => '2026-01-25', 'lines' => [
            ['account_id' => $intExp->id, 'type' => 'debit', 'amount' => 20000.00],
            ['account_id' => $cash->id, 'type' => 'credit', 'amount' => 20000.00],
        ]])->post();

        // Cash=180k, AR=200k, Inv=20k -> Current Assets=400k, Current Liab=100k -> Current Ratio = 4.0, Quick = 3.8, Cash = 1.8
        // Revenue=200k, COGS=80k -> Gross Margin = 60%, Net Income=100k -> Net Margin = 50%, EBIT=120k -> Interest Coverage = 6.0
        $ratios = FinCore::getFinancialRatios('2026-01-01', '2026-01-31');

        $this->assertEquals(4.0, $ratios['liquidity']['current_ratio']);
        $this->assertEquals(3.8, $ratios['liquidity']['quick_ratio']);
        $this->assertEquals(1.8, $ratios['liquidity']['cash_ratio']);
        $this->assertEquals(6.0, $ratios['solvency']['interest_coverage']);
        $this->assertEquals(60.0, $ratios['profitability']['gross_profit_margin_pct']);
        $this->assertEquals(50.0, $ratios['profitability']['net_profit_margin_pct']);

        $trends = FinCore::getFinancialRatioTrends([
            ['label' => 'Jan 2026', 'start_date' => '2026-01-01', 'end_date' => '2026-01-31'],
        ]);
        $this->assertArrayHasKey('Jan 2026', $trends);
    }
}
