<?php

namespace Nml\FinCore\Tests\Unit;

use Nml\FinCore\Enums\AccountType;
use Nml\FinCore\Facades\FinCore;
use Nml\FinCore\Models\Account;
use Nml\FinCore\Models\Tax;
use Nml\FinCore\Tests\TestCase;

class TaxEngineTest extends TestCase
{
    protected Account $bankAccount;
    protected Account $apAccount;
    protected Account $expenseAccount;
    protected Account $outputVatAccount;
    protected Account $inputVatAccount;
    protected Account $ssclAccount;
    protected Account $whtPayableAccount;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bankAccount = Account::create(['code' => '1010', 'name' => 'Bank', 'type' => AccountType::ASSET->value, 'subtype' => 'bank']);
        $this->inputVatAccount = Account::create(['code' => '1350', 'name' => 'Input VAT Receivable', 'type' => AccountType::ASSET->value, 'subtype' => 'current_asset']);
        $this->apAccount = Account::create(['code' => '2000', 'name' => 'Accounts Payable', 'type' => AccountType::LIABILITY->value, 'subtype' => 'payable']);
        $this->outputVatAccount = Account::create(['code' => '2150', 'name' => 'Output VAT Payable', 'type' => AccountType::LIABILITY->value, 'subtype' => 'current_liability']);
        $this->ssclAccount = Account::create(['code' => '2160', 'name' => 'SSCL Levy Payable', 'type' => AccountType::LIABILITY->value, 'subtype' => 'current_liability']);
        $this->whtPayableAccount = Account::create(['code' => '2170', 'name' => 'WHT Payable', 'type' => AccountType::LIABILITY->value, 'subtype' => 'current_liability']);
        $this->expenseAccount = Account::create(['code' => '5100', 'name' => 'Software Services Expense', 'type' => AccountType::EXPENSE->value, 'subtype' => 'operating_expense']);
    }

    public function test_multi_tier_compound_tax_and_exemption_certificate(): void
    {
        // Tier 1: SSCL 2.5% (non-compound), Tier 2: VAT 18% (compound on Base + SSCL)
        $sscl = Tax::create([
            'name'           => 'SSCL 2.5%',
            'code'           => 'SSCL-2.5',
            'rate'           => 2.5,
            'tax_category'   => 'levy',
            'is_compound'    => false,
            'compound_order' => 1,
            'account_id'     => $this->ssclAccount->id,
        ]);

        $vat = Tax::create([
            'name'           => 'VAT 18%',
            'code'           => 'VAT-18',
            'rate'           => 18.0,
            'tax_category'   => 'output_vat',
            'is_compound'    => true,
            'compound_order' => 2,
            'account_id'     => $this->outputVatAccount->id,
        ]);

        // Base 100,000 -> SSCL = 2,500 -> Compound VAT = 18% of 102,500 = 18,450 -> Total Tax = 20,950
        $calc = FinCore::calculateCompoundTaxes(100000.00, [$sscl->id, $vat->id]);

        $this->assertEquals(100000.00, $calc['base_amount']);
        $this->assertEquals(2500.00, $calc['lines'][0]['tax_amount']);
        $this->assertEquals(102500.00, $calc['lines'][1]['taxable_amount']);
        $this->assertEquals(18450.00, $calc['lines'][1]['tax_amount']);
        $this->assertEquals(20950.00, $calc['total_tax']);
        $this->assertEquals(120950.00, $calc['grand_total']);

        // Register BOI exemption certificate for Customer #77 -> 0 tax
        FinCore::registerTaxExemption([
            'certificate_number' => 'BOI-EX-2026-001',
            'partnerable_type'   => 'App\\Models\\Customer',
            'partnerable_id'     => 77,
            'tax_id'             => null, // exempt from all taxes
            'valid_from'         => '2026-01-01',
            'valid_to'           => '2026-12-31',
            'reason'             => 'BOI Export Zone Exemption',
        ]);

        $exemptCalc = FinCore::calculateCompoundTaxes(100000.00, [$sscl->id, $vat->id], 'App\\Models\\Customer', 77, '2026-06-15');
        $this->assertTrue($exemptCalc['is_exempt']);
        $this->assertEquals(0.00, $exemptCalc['total_tax']);
        $this->assertEquals(100000.00, $exemptCalc['grand_total']);
    }

    public function test_vendor_payment_with_withholding_tax_and_certificate(): void
    {
        $wht = Tax::create([
            'name'         => 'WHT Professional Services 5%',
            'code'         => 'WHT-5',
            'rate'         => 5.0,
            'tax_category' => 'withholding',
            'account_id'   => $this->whtPayableAccount->id,
        ]);

        $res = FinCore::postVendorPaymentWithWht([
            'date'               => '2026-05-15',
            'reference'          => 'PAY-V-101',
            'wht_tax_id'         => $wht->id,
            'gross_amount'       => 200000.00,
            'payable_account_id' => $this->apAccount->id,
            'bank_account_id'    => $this->bankAccount->id,
            'partnerable_type'   => 'App\\Models\\Vendor',
            'partnerable_id'     => 19,
            'description'        => 'Consulting fee settlement',
        ]);

        $this->assertEquals(10000.00, $res['wht_amount']);
        $this->assertEquals(190000.00, $res['net_paid']);
        $this->assertNotNull($res['certificate']->certificate_number);
        $this->assertEquals(200000.00, $res['journal_entry']->getDebitSum());
        $this->assertEquals(200000.00, $res['journal_entry']->getCreditSum());
    }

    public function test_reverse_charge_vat_and_tax_audit_summary(): void
    {
        $outputVat = Tax::create([
            'name'                      => 'Reverse Charge VAT 18%',
            'code'                      => 'RC-VAT-18',
            'rate'                      => 18.0,
            'tax_category'              => 'reverse_charge',
            'account_id'                => $this->outputVatAccount->id,
            'reverse_charge_account_id' => $this->inputVatAccount->id,
        ]);

        $inputVat = Tax::create([
            'name'         => 'Input VAT 18%',
            'code'         => 'IN-VAT-18',
            'rate'         => 18.0,
            'tax_category' => 'input_vat',
            'account_id'   => $this->inputVatAccount->id,
        ]);

        $entry = FinCore::postReverseChargeEntry([
            'date'               => '2026-05-20',
            'reference'          => 'AWS-2026-05',
            'tax_id'             => $outputVat->id,
            'amount'             => 100000.00,
            'expense_account_id' => $this->expenseAccount->id,
            'payable_account_id' => $this->apAccount->id,
            'description'        => 'Imported cloud services',
        ]);

        $this->assertEquals(118000.00, $entry->getDebitSum());
        $this->assertEquals(118000.00, $entry->getCreditSum());

        $summary = FinCore::getTaxAuditSummary('2026-05-01', '2026-05-31');
        $this->assertEquals(18000.00, $summary['output_vat_total']);
        $this->assertEquals(18000.00, $summary['input_vat_total']);
        $this->assertEquals(0.00, $summary['net_vat_payable']); // Neutralized by reverse charge
    }
}
