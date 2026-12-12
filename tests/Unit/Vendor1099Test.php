<?php

namespace Nml\FinCore\Tests\Unit;

use Nml\FinCore\Enums\AccountType;
use Nml\FinCore\Facades\FinCore;
use Nml\FinCore\Models\Account;
use Nml\FinCore\Tests\TestCase;

class Vendor1099Test extends TestCase
{
    public function test_1099_threshold_aggregation_and_electronic_file_export(): void
    {
        $bank = Account::create(['code' => '1100', 'name' => 'Bank', 'type' => AccountType::ASSET->value, 'subtype' => 'bank']);
        $ap = Account::create(['code' => '2000', 'name' => 'AP', 'type' => AccountType::LIABILITY->value, 'subtype' => 'payable']);

        FinCore::registerVendorTaxProfile([
            'partnerable_type'    => 'App\\Models\\Vendor',
            'partnerable_id'      => 1,
            'vendor_name'         => 'Jane Consultant LLC',
            'tin'                 => '12-3456789',
            'classification'      => '1099-NEC',
            'w9_status'           => 'verified',
            'statutory_threshold' => 600.00,
        ]);

        FinCore::registerVendorTaxProfile([
            'partnerable_type'    => 'App\\Models\\Vendor',
            'partnerable_id'      => 2,
            'vendor_name'         => 'Small Freelancer',
            'tin'                 => '98-7654321',
            'classification'      => '1099-NEC',
            'w9_status'           => 'received',
            'statutory_threshold' => 600.00,
        ]);

        // Vendor 1 paid 1,500 (meets threshold); Vendor 2 paid 400 (below threshold)
        FinCore::createJournalEntry(['date' => '2026-03-10', 'lines' => [
            ['account_id' => $ap->id, 'type' => 'debit', 'amount' => 1500.00, 'partnerable_type' => 'App\\Models\\Vendor', 'partnerable_id' => 1],
            ['account_id' => $bank->id, 'type' => 'credit', 'amount' => 1500.00],
        ]])->post();

        FinCore::createJournalEntry(['date' => '2026-04-10', 'lines' => [
            ['account_id' => $ap->id, 'type' => 'debit', 'amount' => 400.00, 'partnerable_type' => 'App\\Models\\Vendor', 'partnerable_id' => 2],
            ['account_id' => $bank->id, 'type' => 'credit', 'amount' => 400.00],
        ]])->post();

        $report = FinCore::generate1099Report(2026, '1099-NEC');
        $this->assertEquals(1, $report['reportable_count']);
        $this->assertEquals(1500.00, $report['total_reportable']);
        $this->assertCount(1, $report['below_threshold']);

        $csv = FinCore::export1099ElectronicFile(2026, '1099-NEC');
        $this->assertStringContainsString('Jane Consultant LLC', $csv);
        $this->assertStringNotContainsString('Small Freelancer', $csv);
    }
}
