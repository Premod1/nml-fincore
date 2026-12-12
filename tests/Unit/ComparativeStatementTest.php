<?php

namespace Nml\FinCore\Tests\Unit;

use Nml\FinCore\Enums\AccountType;
use Nml\FinCore\Facades\FinCore;
use Nml\FinCore\Models\Account;
use Nml\FinCore\Tests\TestCase;

class ComparativeStatementTest extends TestCase
{
    public function test_qoq_comparative_income_statement_and_balance_sheet_variance(): void
    {
        $bank = Account::create(['code' => '1100', 'name' => 'Bank', 'type' => AccountType::ASSET->value, 'subtype' => 'bank']);
        $sales = Account::create(['code' => '4000', 'name' => 'Sales', 'type' => AccountType::REVENUE->value, 'subtype' => 'operating_revenue']);
        $exp = Account::create(['code' => '5100', 'name' => 'OpEx', 'type' => AccountType::EXPENSE->value, 'subtype' => 'operating_expense']);

        // Q1: Rev 100k, Exp 40k -> Net 60k
        FinCore::createJournalEntry(['date' => '2026-02-15', 'lines' => [
            ['account_id' => $bank->id, 'type' => 'debit', 'amount' => 100000.00],
            ['account_id' => $sales->id, 'type' => 'credit', 'amount' => 100000.00],
        ]])->post();
        FinCore::createJournalEntry(['date' => '2026-02-20', 'lines' => [
            ['account_id' => $exp->id, 'type' => 'debit', 'amount' => 40000.00],
            ['account_id' => $bank->id, 'type' => 'credit', 'amount' => 40000.00],
        ]])->post();

        // Q2: Rev 150k (+50%), Exp 60k (+50%) -> Net 90k (+50%)
        FinCore::createJournalEntry(['date' => '2026-05-15', 'lines' => [
            ['account_id' => $bank->id, 'type' => 'debit', 'amount' => 150000.00],
            ['account_id' => $sales->id, 'type' => 'credit', 'amount' => 150000.00],
        ]])->post();
        FinCore::createJournalEntry(['date' => '2026-05-20', 'lines' => [
            ['account_id' => $exp->id, 'type' => 'debit', 'amount' => 60000.00],
            ['account_id' => $bank->id, 'type' => 'credit', 'amount' => 60000.00],
        ]])->post();

        $compPnl = FinCore::getComparativeIncomeStatement([
            ['label' => 'Q1 2026', 'start_date' => '2026-01-01', 'end_date' => '2026-03-31'],
            ['label' => 'Q2 2026', 'start_date' => '2026-04-01', 'end_date' => '2026-06-30'],
        ]);

        $this->assertEquals(50000.00, $compPnl['periods'][1]['variance']['revenue_diff']);
        $this->assertEquals(50.0, $compPnl['periods'][1]['variance']['revenue_pct']);
        $this->assertEquals(30000.00, $compPnl['periods'][1]['variance']['net_income_diff']);
        $this->assertEquals(50.0, $compPnl['periods'][1]['variance']['net_income_pct']);

        $compBs = FinCore::getComparativeBalanceSheet([
            ['label' => 'End Q1', 'date' => '2026-03-31'],
            ['label' => 'End Q2', 'date' => '2026-06-30'],
        ]);

        $this->assertEquals(60000.00, $compBs['periods'][0]['assets']);
        $this->assertEquals(150000.00, $compBs['periods'][1]['assets']);
        $this->assertEquals(90000.00, $compBs['periods'][1]['variance']['assets_diff']);
        $this->assertEquals(150.0, $compBs['periods'][1]['variance']['assets_pct']);
    }
}
