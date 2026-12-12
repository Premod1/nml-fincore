<?php

namespace Nml\FinCore\Tests\Unit;

use Nml\FinCore\Enums\AccountType;
use Nml\FinCore\Exceptions\AccountingException;
use Nml\FinCore\Facades\FinCore;
use Nml\FinCore\Models\Account;
use Nml\FinCore\Tests\TestCase;

class PaymentRunTest extends TestCase
{
    public function test_sepa_xml_nacha_csv_generation_and_bulk_dispatch(): void
    {
        $bank = Account::create(['code' => '1100', 'name' => 'Bank', 'type' => AccountType::ASSET->value, 'subtype' => 'bank']);
        $ap = Account::create(['code' => '2000', 'name' => 'Accounts Payable', 'type' => AccountType::LIABILITY->value, 'subtype' => 'payable']);

        $items = [
            ['vendor_name' => 'Alpha Supplies', 'vendor_account' => 'DE89370400440532013001', 'routing_or_bic' => '021000021', 'amount' => 35000.00, 'reference' => 'BILL-01', 'partnerable_type' => 'App\\Models\\Vendor', 'partnerable_id' => 1],
            ['vendor_name' => 'Beta Logistics', 'vendor_account' => 'DE89370400440532013002', 'routing_or_bic' => '021000021', 'amount' => 15000.00, 'reference' => 'BILL-02', 'partnerable_type' => 'App\\Models\\Vendor', 'partnerable_id' => 2],
        ];

        $sepa = FinCore::createPaymentRun(['payment_date' => '2026-06-25', 'bank_account_id' => $bank->id, 'ap_account_id' => $ap->id, 'format' => 'sepa_xml', 'currency' => 'EUR', 'items' => $items]);
        $this->assertStringContainsString('pain.001.001.03', $sepa->file_content);
        $this->assertStringContainsString('<CtrlSum>50000.00</CtrlSum>', $sepa->file_content);

        $nacha = FinCore::createPaymentRun(['payment_date' => '2026-06-25', 'bank_account_id' => $bank->id, 'ap_account_id' => $ap->id, 'format' => 'nacha_ach', 'currency' => 'USD', 'items' => $items]);
        $this->assertStringContainsString('101 ', $nacha->file_content);
        $this->assertStringContainsString('622', $nacha->file_content);

        $csv = FinCore::createPaymentRun(['payment_date' => '2026-06-25', 'bank_account_id' => $bank->id, 'ap_account_id' => $ap->id, 'format' => 'csv', 'currency' => 'LKR', 'items' => $items]);
        $this->assertStringContainsString('Alpha Supplies', $csv->file_content);

        // Dispatch SEPA run -> posts bulk AP settlement entry
        $dispatched = FinCore::dispatchPaymentRun($sepa->id, userId: 1);
        $this->assertEquals('dispatched', $dispatched->status);
        $this->assertEquals(50000.00, $dispatched->journalEntry->getDebitSum());
        $this->assertEquals(50000.00, $dispatched->journalEntry->getCreditSum());

        // Re-dispatching must throw (idempotency guard)
        $this->expectException(AccountingException::class);
        FinCore::dispatchPaymentRun($sepa->id);
    }
}
