<?php

namespace Nml\FinCore\Tests\Unit;

use Nml\FinCore\Enums\AccountType;
use Nml\FinCore\Exceptions\AccountingException;
use Nml\FinCore\Facades\FinCore;
use Nml\FinCore\Models\Account;
use Nml\FinCore\Tests\TestCase;

class PettyCashTest extends TestCase
{
    public function test_imprest_float_disbursements_and_auto_replenishment(): void
    {
        $bank = Account::create(['code' => '1100', 'name' => 'Bank', 'type' => AccountType::ASSET->value, 'subtype' => 'bank']);
        $pettyCash = Account::create(['code' => '1000', 'name' => 'Colombo Petty Cash', 'type' => AccountType::ASSET->value, 'subtype' => 'cash']);
        $officeExp = Account::create(['code' => '5300', 'name' => 'Office Supplies', 'type' => AccountType::EXPENSE->value, 'subtype' => 'operating_expense']);

        $fund = FinCore::createPettyCashFund([
            'code'                    => 'PCF-CMB',
            'name'                    => 'Colombo Office Imprest',
            'petty_cash_account_id'   => $pettyCash->id,
            'funding_bank_account_id' => $bank->id,
            'custodian_name'          => 'Nimal Perera',
            'float_limit'             => 25000.00,
            'replenishment_threshold' => 5000.00,
            'date'                    => '2026-06-01',
        ]);

        $this->assertEquals(25000.00, $fund->current_balance);
        $this->assertEquals(25000.00, $pettyCash->getCurrentBalance());

        // Disburse 15,000 -> balance 10,000 (above threshold)
        $v1 = FinCore::recordPettyCashVoucher($fund->id, [
            'date'               => '2026-06-05',
            'expense_account_id' => $officeExp->id,
            'amount'             => 15000.00,
            'payee'              => 'Stationery Mart',
            'receipt_reference'  => 'RCPT-901',
            'description'        => 'Printer toner & paper',
        ], autoReplenish: true);

        $this->assertEquals(10000.00, $v1['fund']->current_balance);
        $this->assertFalse($v1['needs_replenishment']);
        $this->assertNull($v1['replenishment_entry']);

        // Disburse 6,000 -> balance dips to 4,000 (<= 5,000 threshold) -> auto-replenishes 21,000 back to 25,000!
        $v2 = FinCore::recordPettyCashVoucher($fund->id, [
            'date'               => '2026-06-10',
            'expense_account_id' => $officeExp->id,
            'amount'             => 6000.00,
            'payee'              => 'Courier Express',
            'receipt_reference'  => 'RCPT-902',
        ], autoReplenish: true);

        $this->assertNotNull($v2['replenishment_entry']);
        $this->assertEquals(21000.00, $v2['replenishment_entry']->getDebitSum());
        $this->assertEquals(25000.00, $v2['fund']->current_balance);
        $this->assertEquals(25000.00, $pettyCash->getCurrentBalance());
        $this->assertEquals(21000.00, $officeExp->getCurrentBalance());

        // Exceeding float balance must fail
        $this->expectException(AccountingException::class);
        FinCore::recordPettyCashVoucher($fund->id, [
            'expense_account_id' => $officeExp->id,
            'amount'             => 30000.00,
        ]);
    }
}
