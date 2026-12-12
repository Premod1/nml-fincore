<?php

namespace Nml\FinCore\Tests\Unit;

use Nml\FinCore\Enums\AccountType;
use Nml\FinCore\Facades\FinCore;
use Nml\FinCore\Models\Account;
use Nml\FinCore\Tests\TestCase;

class JournalTemplateTest extends TestCase
{
    public function test_parameterized_payroll_template_and_artisan_instantiation(): void
    {
        $salaryExp = Account::create(['code' => '5100', 'name' => 'Salaries Expense', 'type' => AccountType::EXPENSE->value, 'subtype' => 'operating_expense']);
        $epfPayable = Account::create(['code' => '2200', 'name' => 'EPF Payable', 'type' => AccountType::LIABILITY->value, 'subtype' => 'current_liability']);
        $bank = Account::create(['code' => '1100', 'name' => 'Bank', 'type' => AccountType::ASSET->value, 'subtype' => 'bank']);

        FinCore::createJournalTemplate([
            'code'         => 'TPL-PAYROLL',
            'name'         => 'Monthly Payroll Disbursement',
            'parameters'   => ['base_salary' => 0],
            'lines_schema' => [
                ['account_id' => $salaryExp->id, 'type' => 'debit', 'formula' => 'base_salary', 'description' => 'Gross Salary'],
                ['account_id' => $epfPayable->id, 'type' => 'credit', 'formula' => 'base_salary * 8%', 'description' => 'Employee EPF 8%'],
                ['account_id' => $bank->id, 'type' => 'credit', 'formula' => 'base_salary * 92%', 'description' => 'Net Salary Bank Transfer'],
            ],
        ]);

        // Programmatic instantiation into posted entry
        $entry = FinCore::instantiateJournalTemplate('TPL-PAYROLL', ['base_salary' => 100000], '2026-06-30', autoPost: true);
        $this->assertEquals('posted', $entry->status->value);
        $this->assertEquals(100000.00, $entry->getDebitSum());
        $this->assertEquals(100000.00, $entry->getCreditSum());
        $this->assertEquals(8000.00, $epfPayable->getCurrentBalance());

        // Artisan CLI instantiation
        $this->artisan('fincore:instantiate-template', [
            'code'    => 'TPL-PAYROLL',
            '--param' => ['base_salary=50000'],
            '--date'  => '2026-07-31',
            '--post'  => true,
        ])->assertExitCode(0);

        $this->assertEquals(12000.00, $epfPayable->getCurrentBalance());
    }
}
