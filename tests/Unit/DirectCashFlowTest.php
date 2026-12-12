<?php

namespace Nml\FinCore\Tests\Unit;

use Nml\FinCore\Enums\AccountType;
use Nml\FinCore\Facades\FinCore;
use Nml\FinCore\Models\Account;
use Nml\FinCore\Tests\TestCase;

class DirectCashFlowTest extends TestCase
{
    public function test_direct_cash_flow_statement_categories_and_net_income_reconciliation(): void
    {
        $bank = Account::create(['code' => '1100', 'name' => 'Bank', 'type' => AccountType::ASSET->value, 'subtype' => 'bank']);
        $equip = Account::create(['code' => '1500', 'name' => 'Equipment', 'type' => AccountType::ASSET->value, 'subtype' => 'fixed_asset']);
        $loan = Account::create(['code' => '2500', 'name' => 'Bank Loan', 'type' => AccountType::LIABILITY->value, 'subtype' => 'non_current_liability']);
        $sales = Account::create(['code' => '4000', 'name' => 'Sales', 'type' => AccountType::REVENUE->value, 'subtype' => 'operating_revenue']);
        $wages = Account::create(['code' => '5100', 'name' => 'Wages', 'type' => AccountType::EXPENSE->value, 'subtype' => 'operating_expense']);
        $supplierExp = Account::create(['code' => '5200', 'name' => 'Supplies', 'type' => AccountType::EXPENSE->value, 'subtype' => 'operating_expense']);
        $taxExp = Account::create(['code' => '5300', 'name' => 'Income Tax', 'type' => AccountType::EXPENSE->value, 'subtype' => 'operating_expense']);

        // 1. Customer cash receipt: +200,000
        FinCore::createJournalEntry([
            'date'  => '2026-06-05',
            'lines' => [
                ['account_id' => $bank->id, 'type' => 'debit', 'amount' => 200000.00, 'cash_flow_tag' => 'customer_receipts'],
                ['account_id' => $sales->id, 'type' => 'credit', 'amount' => 200000.00],
            ],
        ])->post();

        // 2. Supplier payment: -60,000
        FinCore::createJournalEntry([
            'date'  => '2026-06-10',
            'lines' => [
                ['account_id' => $supplierExp->id, 'type' => 'debit', 'amount' => 60000.00],
                ['account_id' => $bank->id, 'type' => 'credit', 'amount' => 60000.00, 'cash_flow_tag' => 'supplier_payments'],
            ],
        ])->post();

        // 3. Employee wages: -40,000
        FinCore::createJournalEntry([
            'date'  => '2026-06-15',
            'lines' => [
                ['account_id' => $wages->id, 'type' => 'debit', 'amount' => 40000.00],
                ['account_id' => $bank->id, 'type' => 'credit', 'amount' => 40000.00, 'cash_flow_tag' => 'employee_wages'],
            ],
        ])->post();

        // 4. Taxes paid: -15,000
        FinCore::createJournalEntry([
            'date'  => '2026-06-20',
            'lines' => [
                ['account_id' => $taxExp->id, 'type' => 'debit', 'amount' => 15000.00],
                ['account_id' => $bank->id, 'type' => 'credit', 'amount' => 15000.00, 'cash_flow_tag' => 'taxes_paid'],
            ],
        ])->post();

        // 5. Investing outflow (Equipment purchase): -50,000
        FinCore::createJournalEntry([
            'date'  => '2026-06-22',
            'lines' => [
                ['account_id' => $equip->id, 'type' => 'debit', 'amount' => 50000.00],
                ['account_id' => $bank->id, 'type' => 'credit', 'amount' => 50000.00, 'cash_flow_tag' => 'investing_outflow'],
            ],
        ])->post();

        // 6. Financing inflow (Bank loan): +100,000
        FinCore::createJournalEntry([
            'date'  => '2026-06-25',
            'lines' => [
                ['account_id' => $bank->id, 'type' => 'debit', 'amount' => 100000.00, 'cash_flow_tag' => 'financing_inflow'],
                ['account_id' => $loan->id, 'type' => 'credit', 'amount' => 100000.00],
            ],
        ])->post();

        $cf = FinCore::getDirectCashFlowStatement('2026-06-01', '2026-06-30');

        $this->assertEquals('direct', $cf['method']);
        $this->assertEquals(200000.00, $cf['operating_activities']['customer_receipts']);
        $this->assertEquals(-60000.00, $cf['operating_activities']['supplier_payments']);
        $this->assertEquals(-40000.00, $cf['operating_activities']['employee_wages']);
        $this->assertEquals(-15000.00, $cf['operating_activities']['taxes_paid']);
        $this->assertEquals(85000.00, $cf['operating_activities']['total']);
        $this->assertEquals(-50000.00, $cf['investing_activities']['total']);
        $this->assertEquals(100000.00, $cf['financing_activities']['total']);
        $this->assertEquals(135000.00, $cf['net_increase_decrease']);
        $this->assertEquals(135000.00, $cf['ending_cash']);
        $this->assertTrue($cf['is_reconciled']);
        $this->assertEquals(85000.00, $cf['reconciliation_matrix']['net_income']);
        $this->assertEquals(0.00, $cf['reconciliation_matrix']['non_cash_and_working_capital_variance']);
    }
}
