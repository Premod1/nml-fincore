<?php

namespace Nml\FinCore\Tests\Unit;

use Nml\FinCore\Enums\AccountType;
use Nml\FinCore\Facades\FinCore;
use Nml\FinCore\Models\Account;
use Nml\FinCore\Tests\TestCase;

class ComplianceExportTest extends TestCase
{
    public function test_saft_xml_xbrl_and_multi_tab_excel_exports(): void
    {
        $bank = Account::create(['code' => '1100', 'name' => 'Bank', 'type' => AccountType::ASSET->value, 'subtype' => 'bank']);
        $sales = Account::create(['code' => '4000', 'name' => 'Sales Revenue', 'type' => AccountType::REVENUE->value, 'subtype' => 'operating_revenue']);

        FinCore::createJournalEntry(['date' => '2026-06-15', 'description' => 'Export sale', 'lines' => [
            ['account_id' => $bank->id, 'type' => 'debit', 'amount' => 75000.00],
            ['account_id' => $sales->id, 'type' => 'credit', 'amount' => 75000.00],
        ]])->post();

        $saft = FinCore::exportSaftXml('2026-06-01', '2026-06-30', ['name' => 'NML Holdings']);
        $this->assertStringContainsString('urn:OECD:StandardAuditFile-Tax:2.00', $saft);
        $this->assertStringContainsString('<TotalDebit>75000.00</TotalDebit>', $saft);
        $this->assertNotFalse(simplexml_load_string($saft));

        $xbrl = FinCore::exportXbrl('2026-06-01', '2026-06-30', 'NML-LK');
        $this->assertStringContainsString('ifrs-full:Revenue', $xbrl);
        $this->assertStringContainsString('75000.00', $xbrl);
        $this->assertNotFalse(simplexml_load_string($xbrl));

        $excel = FinCore::exportExcelWorkbook('2026-06-01', '2026-06-30');
        $this->assertStringContainsString('ss:Name="Trial Balance"', $excel);
        $this->assertStringContainsString('ss:Name="Income Statement"', $excel);
        $this->assertStringContainsString('ss:Name="Balance Sheet"', $excel);
        $this->assertStringContainsString('=SUM(', $excel);
        $this->assertNotFalse(simplexml_load_string($excel));
    }
}
