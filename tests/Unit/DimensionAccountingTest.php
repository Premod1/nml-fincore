<?php

namespace Nml\FinCore\Tests\Unit;

use Nml\FinCore\Enums\AccountType;
use Nml\FinCore\Enums\SegmentDimension;
use Nml\FinCore\Exceptions\AccountingException;
use Nml\FinCore\Facades\FinCore;
use Nml\FinCore\Models\Account;
use Nml\FinCore\Tests\TestCase;

class DimensionAccountingTest extends TestCase
{
    protected Account $bankAccount;
    protected Account $salesRevenueAccount;
    protected Account $marketingExpenseAccount;
    protected Account $engineeringExpenseAccount;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bankAccount = Account::create([
            'code'    => '1010',
            'name'    => 'Operating Bank',
            'type'    => AccountType::ASSET->value,
            'subtype' => 'bank',
        ]);

        $this->salesRevenueAccount = Account::create([
            'code'    => '4000',
            'name'    => 'Product Sales Revenue',
            'type'    => AccountType::REVENUE->value,
            'subtype' => 'operating_revenue',
        ]);

        $this->marketingExpenseAccount = Account::create([
            'code'    => '5100',
            'name'    => 'Marketing & Ads Expense',
            'type'    => AccountType::EXPENSE->value,
            'subtype' => 'operating_expense',
        ]);

        $this->engineeringExpenseAccount = Account::create([
            'code'    => '5200',
            'name'    => 'Cloud Infrastructure Expense',
            'type'    => AccountType::EXPENSE->value,
            'subtype' => 'operating_expense',
        ]);
    }

    public function test_multi_dimensional_segment_income_statement_and_breakdown(): void
    {
        FinCore::createSegment(['dimension' => 'profit_center', 'code' => 'PC-SAAS', 'name' => 'SaaS Division']);
        FinCore::createSegment(['dimension' => 'profit_center', 'code' => 'PC-RETAIL', 'name' => 'Retail Division']);
        FinCore::createSegment(['dimension' => 'cost_center', 'code' => 'CC-ENG', 'name' => 'Engineering']);
        FinCore::createSegment(['dimension' => 'cost_center', 'code' => 'CC-MKT', 'name' => 'Marketing']);
        FinCore::createSegment(['dimension' => 'department', 'code' => 'DEPT-TECH', 'name' => 'Technology']);
        FinCore::createSegment(['dimension' => 'project', 'code' => 'PRJ-ALPHA', 'name' => 'Project Alpha']);

        // Entry 1: SaaS Revenue + Project Alpha
        $e1 = FinCore::createJournalEntry([
            'date'        => '2026-05-10',
            'reference'   => 'INV-100',
            'description' => 'SaaS enterprise deal',
            'lines'       => [
                ['account_id' => $this->bankAccount->id, 'type' => 'debit', 'amount' => 300000.00],
                [
                    'account_id'         => $this->salesRevenueAccount->id,
                    'type'               => 'credit',
                    'amount'             => 300000.00,
                    'profit_center_code' => 'PC-SAAS',
                    'department_code'    => 'DEPT-TECH',
                    'project_code'       => 'PRJ-ALPHA',
                ],
            ],
        ]);
        $e1->post();

        // Entry 2: Engineering Expense under SaaS + CC-ENG + Project Alpha
        $e2 = FinCore::createJournalEntry([
            'date'        => '2026-05-15',
            'reference'   => 'BILL-201',
            'description' => 'AWS cloud hosting',
            'lines'       => [
                [
                    'account_id'         => $this->engineeringExpenseAccount->id,
                    'type'               => 'debit',
                    'amount'             => 80000.00,
                    'cost_center_code'   => 'CC-ENG',
                    'profit_center_code' => 'PC-SAAS',
                    'department_code'    => 'DEPT-TECH',
                    'project_code'       => 'PRJ-ALPHA',
                ],
                ['account_id' => $this->bankAccount->id, 'type' => 'credit', 'amount' => 80000.00],
            ],
        ]);
        $e2->post();

        // Entry 3: Retail Revenue + Marketing Expense
        $e3 = FinCore::createJournalEntry([
            'date'        => '2026-05-20',
            'reference'   => 'POS-301',
            'description' => 'Retail store sales',
            'lines'       => [
                ['account_id' => $this->bankAccount->id, 'type' => 'debit', 'amount' => 150000.00],
                [
                    'account_id'         => $this->salesRevenueAccount->id,
                    'type'               => 'credit',
                    'amount'             => 150000.00,
                    'profit_center_code' => 'PC-RETAIL',
                ],
            ],
        ]);
        $e3->post();

        $e4 = FinCore::createJournalEntry([
            'date'        => '2026-05-22',
            'reference'   => 'BILL-302',
            'description' => 'Retail ad campaign',
            'lines'       => [
                [
                    'account_id'         => $this->marketingExpenseAccount->id,
                    'type'               => 'debit',
                    'amount'             => 40000.00,
                    'cost_center_code'   => 'CC-MKT',
                    'profit_center_code' => 'PC-RETAIL',
                ],
                ['account_id' => $this->bankAccount->id, 'type' => 'credit', 'amount' => 40000.00],
            ],
        ]);
        $e4->post();

        // 1. Segment-level P&L for PC-SAAS + PRJ-ALPHA
        $saasPnl = FinCore::getSegmentIncomeStatement(
            startDate: '2026-05-01',
            endDate: '2026-05-31',
            segments: ['profit_center' => 'PC-SAAS', 'project' => 'PRJ-ALPHA']
        );

        $this->assertEquals(300000.00, $saasPnl['revenue']['total']);
        $this->assertEquals(80000.00, $saasPnl['expenses']['total']);
        $this->assertEquals(220000.00, $saasPnl['net_income']);

        // 2. Breakdown P&L across all Profit Centers
        $breakdown = FinCore::getSegmentBreakdownReport(
            dimension: SegmentDimension::PROFIT_CENTER->value,
            startDate: '2026-05-01',
            endDate: '2026-05-31'
        );

        $this->assertEquals('SaaS Division', $breakdown['segments']['PC-SAAS']['segment_name']);
        $this->assertEquals(220000.00, $breakdown['segments']['PC-SAAS']['net_income']);
        $this->assertEquals('Retail Division', $breakdown['segments']['PC-RETAIL']['segment_name']);
        $this->assertEquals(110000.00, $breakdown['segments']['PC-RETAIL']['net_income']);
        $this->assertEquals(450000.00, $breakdown['totals']['revenue']);
        $this->assertEquals(120000.00, $breakdown['totals']['expenses']);
        $this->assertEquals(330000.00, $breakdown['totals']['net_income']);
    }

    public function test_mandatory_segment_validation_by_account_classification(): void
    {
        config()->set('accounting.dimensions.enforce_mandatory_segments', true);
        config()->set('accounting.dimensions.mandatory_by_account_type', [
            'expense' => ['cost_center', 'department'],
            'revenue' => ['profit_center'],
        ]);

        // Missing cost_center & department on expense line must throw AccountingException on post
        $missing = FinCore::createJournalEntry([
            'date'        => '2026-05-10',
            'description' => 'Untagged marketing spend',
            'lines'       => [
                ['account_id' => $this->marketingExpenseAccount->id, 'type' => 'debit', 'amount' => 15000.00],
                ['account_id' => $this->bankAccount->id, 'type' => 'credit', 'amount' => 15000.00],
            ],
        ]);

        try {
            $missing->post();
            $this->fail('Expected AccountingException for missing mandatory cost_center segment.');
        } catch (AccountingException $e) {
            $this->assertStringContainsString('cost_center', $e->getMessage());
        }

        // Properly tagged expense posts cleanly
        $valid = FinCore::createJournalEntry([
            'date'        => '2026-05-10',
            'description' => 'Tagged marketing spend',
            'lines'       => [
                [
                    'account_id'       => $this->marketingExpenseAccount->id,
                    'type'             => 'debit',
                    'amount'           => 15000.00,
                    'cost_center_code' => 'CC-MKT',
                    'department_code'  => 'DEPT-GROWTH',
                ],
                ['account_id' => $this->bankAccount->id, 'type' => 'credit', 'amount' => 15000.00],
            ],
        ]);
        $valid->post();
        $this->assertEquals('posted', $valid->fresh()->status->value);
    }

    public function test_per_account_required_dimensions_and_registered_segment_validation(): void
    {
        // Enforce project_code specifically on engineering expense account even if global rule is off
        $this->engineeringExpenseAccount->update([
            'required_dimensions' => ['project'],
        ]);

        config()->set('accounting.dimensions.validate_registered_segments', true);
        FinCore::createSegment(['dimension' => 'project', 'code' => 'PRJ-VALID', 'name' => 'Valid Project']);

        // 1. Missing per-account required project_code throws
        $e1 = FinCore::createJournalEntry([
            'date'  => '2026-05-10',
            'lines' => [
                ['account_id' => $this->engineeringExpenseAccount->id, 'type' => 'debit', 'amount' => 5000.00],
                ['account_id' => $this->bankAccount->id, 'type' => 'credit', 'amount' => 5000.00],
            ],
        ]);

        try {
            $e1->post();
            $this->fail('Expected AccountingException for missing per-account required project dimension.');
        } catch (AccountingException $e) {
            $this->assertStringContainsString('project', $e->getMessage());
        }

        // 2. Unregistered segment code throws when validate_registered_segments is true
        $e2 = FinCore::createJournalEntry([
            'date'  => '2026-05-10',
            'lines' => [
                [
                    'account_id'   => $this->engineeringExpenseAccount->id,
                    'type'         => 'debit',
                    'amount'       => 5000.00,
                    'project_code' => 'PRJ-UNKNOWN',
                ],
                ['account_id' => $this->bankAccount->id, 'type' => 'credit', 'amount' => 5000.00],
            ],
        ]);

        try {
            $e2->post();
            $this->fail('Expected AccountingException for unregistered segment code.');
        } catch (AccountingException $e) {
            $this->assertStringContainsString('PRJ-UNKNOWN', $e->getMessage());
        }

        // 3. Valid registered segment posts cleanly
        $e3 = FinCore::createJournalEntry([
            'date'  => '2026-05-10',
            'lines' => [
                [
                    'account_id'   => $this->engineeringExpenseAccount->id,
                    'type'         => 'debit',
                    'amount'       => 5000.00,
                    'project_code' => 'PRJ-VALID',
                ],
                ['account_id' => $this->bankAccount->id, 'type' => 'credit', 'amount' => 5000.00],
            ],
        ]);
        $e3->post();
        $this->assertEquals('posted', $e3->fresh()->status->value);
    }

    public function test_cost_center_budget_variance_reporting(): void
    {
        // Budget Rs. 100,000 for CC-ENG cloud hosting, Rs. 50,000 for CC-MKT ads
        FinCore::setSegmentBudget($this->engineeringExpenseAccount->id, 'cost_center', 'CC-ENG', 2026, 6, 100000.00);
        FinCore::setSegmentBudget($this->marketingExpenseAccount->id, 'cost_center', 'CC-MKT', 2026, 6, 50000.00);

        // Actuals: CC-ENG spends 85,000 (Favorable +15,000), CC-MKT spends 65,000 (Unfavorable -15,000)
        $entry = FinCore::createJournalEntry([
            'date'  => '2026-06-15',
            'lines' => [
                [
                    'account_id'       => $this->engineeringExpenseAccount->id,
                    'type'             => 'debit',
                    'amount'           => 85000.00,
                    'cost_center_code' => 'CC-ENG',
                ],
                [
                    'account_id'       => $this->marketingExpenseAccount->id,
                    'type'             => 'debit',
                    'amount'           => 65000.00,
                    'cost_center_code' => 'CC-MKT',
                ],
                [
                    'account_id' => $this->bankAccount->id,
                    'type'       => 'credit',
                    'amount'     => 150000.00,
                ],
            ],
        ]);
        $entry->post();

        $report = FinCore::getCostCenterVarianceReport(year: 2026, month: 6);
        $this->assertCount(2, $report);

        $eng = collect($report)->firstWhere('segment_code', 'CC-ENG');
        $mkt = collect($report)->firstWhere('segment_code', 'CC-MKT');

        $this->assertEquals(100000.00, $eng['budget_amount']);
        $this->assertEquals(85000.00, $eng['actual_amount']);
        $this->assertEquals(15000.00, $eng['variance']);
        $this->assertEquals(15.0, $eng['variance_percentage']);
        $this->assertEquals('Favorable', $eng['status']);

        $this->assertEquals(50000.00, $mkt['budget_amount']);
        $this->assertEquals(65000.00, $mkt['actual_amount']);
        $this->assertEquals(-15000.00, $mkt['variance']);
        $this->assertEquals(-30.0, $mkt['variance_percentage']);
        $this->assertEquals('Unfavorable', $mkt['status']);
    }
}
