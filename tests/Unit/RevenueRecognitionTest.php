<?php

namespace Nml\FinCore\Tests\Unit;

use Nml\FinCore\Enums\AccountType;
use Nml\FinCore\Enums\RecognitionLineStatus;
use Nml\FinCore\Enums\RecognitionMethod;
use Nml\FinCore\Enums\RecognitionScheduleStatus;
use Nml\FinCore\Enums\RecognitionType;
use Nml\FinCore\Exceptions\AccountingException;
use Nml\FinCore\Facades\FinCore;
use Nml\FinCore\Models\Account;
use Nml\FinCore\Models\FiscalPeriod;
use Nml\FinCore\Models\FiscalYear;
use Nml\FinCore\Tests\TestCase;

class RevenueRecognitionTest extends TestCase
{
    protected Account $bankAccount;
    protected Account $deferredRevenueAccount;
    protected Account $subscriptionRevenueAccount;
    protected Account $prepaidExpenseAccount;
    protected Account $insuranceExpenseAccount;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bankAccount = Account::create([
            'code'    => '1010',
            'name'    => 'Operating Bank Account',
            'type'    => AccountType::ASSET->value,
            'subtype' => 'bank',
        ]);

        $this->prepaidExpenseAccount = Account::create([
            'code'    => '1300',
            'name'    => 'Prepaid Insurance',
            'type'    => AccountType::ASSET->value,
            'subtype' => 'current_asset',
        ]);

        $this->deferredRevenueAccount = Account::create([
            'code'    => '2300',
            'name'    => 'Deferred Subscription Revenue',
            'type'    => AccountType::LIABILITY->value,
            'subtype' => 'current_liability',
        ]);

        $this->subscriptionRevenueAccount = Account::create([
            'code'    => '4100',
            'name'    => 'SaaS Subscription Revenue',
            'type'    => AccountType::REVENUE->value,
            'subtype' => 'operating_revenue',
        ]);

        $this->insuranceExpenseAccount = Account::create([
            'code'    => '5200',
            'name'    => 'Insurance Expense',
            'type'    => AccountType::EXPENSE->value,
            'subtype' => 'operating_expense',
        ]);
    }

    public function test_straight_line_deferred_revenue_posts_monthly_and_updates_pnl_and_balance_sheet(): void
    {
        // Initial cash receipt booked to Deferred Revenue (Liability)
        $receipt = FinCore::createJournalEntry([
            'date'        => '2026-01-01',
            'reference'   => 'SUB-2026-001',
            'description' => 'Annual SaaS subscription received upfront',
            'lines'       => [
                ['account_id' => $this->bankAccount->id, 'type' => 'debit', 'amount' => 120000.00],
                ['account_id' => $this->deferredRevenueAccount->id, 'type' => 'credit', 'amount' => 120000.00],
            ],
        ]);
        $receipt->post();

        $schedule = FinCore::createRecognitionSchedule([
            'name'                => 'Annual SaaS Plan - Acme Corp',
            'type'                => RecognitionType::DEFERRED_REVENUE->value,
            'method'              => RecognitionMethod::STRAIGHT_LINE->value,
            'deferred_account_id' => $this->deferredRevenueAccount->id,
            'pnl_account_id'      => $this->subscriptionRevenueAccount->id,
            'total_amount'        => 120000.00,
            'start_date'          => '2026-01-01',
            'end_date'            => '2026-12-31',
            'sbu_code'            => 'COLOMBO_SBU',
        ]);

        $this->assertCount(12, $schedule->lines);
        $this->assertEquals(10000.00, $schedule->lines->first()->amount);
        $this->assertEquals(120000.00, round($schedule->lines->sum('amount'), 2));

        // Process Q1 (Jan, Feb, Mar)
        $q1Result = FinCore::processDueRecognitions('2026-03-31');

        $this->assertEquals(3, $q1Result['processed_count']);
        $this->assertEquals(30000.00, $q1Result['total_recognized']);
        $this->assertEmpty($q1Result['schedules_completed']);

        $schedule->refresh();
        $this->assertEquals(30000.00, $schedule->recognized_amount);
        $this->assertEquals(90000.00, $schedule->remaining_amount);
        $this->assertEquals('2026-03-31', $schedule->watermark_date->toDateString());
        $this->assertEquals(RecognitionScheduleStatus::ACTIVE, $schedule->status);

        // Verify Income Statement shows Rs. 30,000 Revenue in Q1
        $pnl = FinCore::getIncomeStatement('2026-01-01', '2026-03-31');
        $this->assertEquals(30000.00, $pnl['revenue']['total']);
        $this->assertEquals(30000.00, $pnl['net_income']);

        // Verify Balance Sheet shows remaining Rs. 90,000 Deferred Revenue Liability
        $bs = FinCore::getBalanceSheet('2026-03-31');
        $this->assertTrue($bs['is_balanced']);
        $this->assertEquals(90000.00, $bs['liabilities']['total']);

        // Process remaining 9 months through year-end
        $yearEndResult = FinCore::processDueRecognitions('2026-12-31');
        $this->assertEquals(9, $yearEndResult['processed_count']);
        $this->assertEquals(90000.00, $yearEndResult['total_recognized']);
        $this->assertContains($schedule->id, $yearEndResult['schedules_completed']);

        $schedule->refresh();
        $this->assertEquals(RecognitionScheduleStatus::COMPLETED, $schedule->status);
        $this->assertEquals(120000.00, $schedule->recognized_amount);
        $this->assertEquals(0.00, $schedule->remaining_amount);
        $this->assertEquals(100.0, $schedule->completion_percentage);
    }

    public function test_straight_line_absorbs_rounding_remainder_on_final_period(): void
    {
        $schedule = FinCore::createRecognitionSchedule([
            'name'                => 'Quarterly Retainer',
            'type'                => RecognitionType::DEFERRED_REVENUE->value,
            'method'              => RecognitionMethod::STRAIGHT_LINE->value,
            'deferred_account_id' => $this->deferredRevenueAccount->id,
            'pnl_account_id'      => $this->subscriptionRevenueAccount->id,
            'total_amount'        => 10000.00,
            'start_date'          => '2026-01-01',
            'end_date'            => '2026-03-31',
        ]);

        $amounts = $schedule->lines->pluck('amount')->all();
        $this->assertEquals([3333.33, 3333.33, 3333.34], $amounts);
        $this->assertEquals(10000.00, round(array_sum($amounts), 2));
    }

    public function test_daily_pro_rata_prepaid_expense_amortization(): void
    {
        // 2026-01-15 to 2026-03-14 = 17 (Jan) + 28 (Feb) + 14 (Mar) = 59 total days
        $schedule = FinCore::createRecognitionSchedule([
            'name'                => 'Short-Term Business Insurance',
            'type'                => RecognitionType::PREPAID_EXPENSE->value,
            'method'              => RecognitionMethod::DAILY_PRO_RATA->value,
            'deferred_account_id' => $this->prepaidExpenseAccount->id,
            'pnl_account_id'      => $this->insuranceExpenseAccount->id,
            'total_amount'        => 59000.00, // Exact Rs. 1,000/day
            'start_date'          => '2026-01-15',
            'end_date'            => '2026-03-14',
        ]);

        $this->assertCount(3, $schedule->lines);
        $this->assertEquals([17, 28, 14], $schedule->lines->pluck('days_count')->all());
        $this->assertEquals([17000.00, 28000.00, 14000.00], $schedule->lines->pluck('amount')->all());

        // Process January only
        $janResult = FinCore::processDueRecognitions('2026-01-31');
        $this->assertEquals(1, $janResult['processed_count']);
        $this->assertEquals(17000.00, $janResult['total_recognized']);

        // Verify Debit Expense, Credit Prepaid Expense
        $entry = $janResult['entries'][0];
        $debitLine = $entry->lines->firstWhere('type', 'debit');
        $creditLine = $entry->lines->firstWhere('type', 'credit');
        $this->assertEquals($this->insuranceExpenseAccount->id, $debitLine->account_id);
        $this->assertEquals($this->prepaidExpenseAccount->id, $creditLine->account_id);
        $this->assertEquals(17000.00, (float) $debitLine->amount);
        $this->assertEquals(17000.00, (float) $creditLine->amount);

        // Process remaining periods
        $finalResult = FinCore::processDueRecognitions('2026-03-31');
        $this->assertEquals(2, $finalResult['processed_count']);
        $this->assertEquals(42000.00, $finalResult['total_recognized']);

        $pnl = FinCore::getIncomeStatement('2026-01-01', '2026-03-31');
        $this->assertEquals(59000.00, $pnl['expenses']['total']);
    }

    public function test_milestone_based_recognition_waits_for_completion(): void
    {
        $schedule = FinCore::createRecognitionSchedule([
            'name'                => 'ERP Implementation Project',
            'type'                => RecognitionType::DEFERRED_REVENUE->value,
            'method'              => RecognitionMethod::MILESTONE->value,
            'deferred_account_id' => $this->deferredRevenueAccount->id,
            'pnl_account_id'      => $this->subscriptionRevenueAccount->id,
            'total_amount'        => 500000.00,
            'start_date'          => '2026-01-01',
            'end_date'            => '2026-06-30',
            'milestones'          => [
                ['name' => 'Discovery & Architecture', 'percentage' => 30, 'scheduled_date' => '2026-02-15'],
                ['name' => 'Core Build & UAT',         'percentage' => 40, 'scheduled_date' => '2026-04-30'],
                ['name' => 'Go-Live Signoff',          'percentage' => 30, 'scheduled_date' => '2026-06-30'],
            ],
        ]);

        $this->assertCount(3, $schedule->lines);
        $this->assertEquals([150000.00, 200000.00, 150000.00], $schedule->lines->pluck('amount')->all());

        // Processing due recognitions before milestones are completed should post nothing
        $beforeComplete = FinCore::processDueRecognitions('2026-06-30');
        $this->assertEquals(0, $beforeComplete['processed_count']);

        // Complete Milestone 1 (auto-post enabled)
        $m1 = FinCore::completeRecognitionMilestone($schedule->lines[0], '2026-02-20', autoPost: true);
        $this->assertEquals(RecognitionLineStatus::POSTED, $m1->status);
        $this->assertNotNull($m1->journal_entry_id);

        $schedule->refresh();
        $this->assertEquals(150000.00, $schedule->recognized_amount);
        $this->assertEquals(350000.00, $schedule->remaining_amount);

        // Complete Milestone 2 without auto-post, then pick it up via batch processor
        $m2 = FinCore::completeRecognitionMilestone($schedule->lines[1], '2026-04-28', autoPost: false);
        $this->assertEquals(RecognitionLineStatus::PENDING, $m2->status);
        $this->assertTrue($m2->is_milestone_completed);

        $batch = FinCore::processDueRecognitions('2026-04-30');
        $this->assertEquals(1, $batch['processed_count']);
        $this->assertEquals(200000.00, $batch['total_recognized']);

        // Complete final milestone
        FinCore::completeRecognitionMilestone($schedule->lines[2], '2026-06-30', autoPost: true);
        $schedule->refresh();
        $this->assertEquals(RecognitionScheduleStatus::COMPLETED, $schedule->status);
        $this->assertEquals(500000.00, $schedule->recognized_amount);
    }

    public function test_idempotency_prevents_duplicate_postings_on_repeated_runs(): void
    {
        $schedule = FinCore::createRecognitionSchedule([
            'name'                => 'Idempotent Subscription',
            'type'                => RecognitionType::DEFERRED_REVENUE->value,
            'method'              => RecognitionMethod::STRAIGHT_LINE->value,
            'deferred_account_id' => $this->deferredRevenueAccount->id,
            'pnl_account_id'      => $this->subscriptionRevenueAccount->id,
            'total_amount'        => 60000.00,
            'start_date'          => '2026-01-01',
            'end_date'            => '2026-06-30',
        ]);

        $firstRun = FinCore::processDueRecognitions('2026-02-28');
        $this->assertEquals(2, $firstRun['processed_count']);
        $this->assertEquals(20000.00, $firstRun['total_recognized']);

        // Re-run for same date and earlier date — must post zero entries
        $secondRun = FinCore::processDueRecognitions('2026-02-28');
        $this->assertEquals(0, $secondRun['processed_count']);
        $this->assertEquals(0.0, $secondRun['total_recognized']);

        $earlierRun = FinCore::processDueRecognitions('2026-01-31');
        $this->assertEquals(0, $earlierRun['processed_count']);

        $schedule->refresh();
        $this->assertEquals(20000.00, $schedule->recognized_amount);
    }

    public function test_prospective_contract_modification_recalculates_unposted_lines(): void
    {
        // Start with 6-month Rs. 60,000 contract (Rs. 10,000/mo)
        $schedule = FinCore::createRecognitionSchedule([
            'name'                => 'Enterprise SaaS License',
            'type'                => RecognitionType::DEFERRED_REVENUE->value,
            'method'              => RecognitionMethod::STRAIGHT_LINE->value,
            'deferred_account_id' => $this->deferredRevenueAccount->id,
            'pnl_account_id'      => $this->subscriptionRevenueAccount->id,
            'total_amount'        => 60000.00,
            'start_date'          => '2026-01-01',
            'end_date'            => '2026-06-30',
        ]);

        // Recognize Jan & Feb (Rs. 20,000)
        FinCore::processDueRecognitions('2026-02-28');

        // Customer upgrades contract to Rs. 100,000 and extends through Oct 31 (8 remaining months: Mar-Oct)
        $modified = FinCore::modifyRecognitionSchedule($schedule, [
            'total_amount' => 100000.00,
            'end_date'     => '2026-10-31',
            'reason'       => 'Mid-term seat expansion + 4 month extension',
        ]);

        $this->assertEquals(100000.00, $modified->total_amount);
        $this->assertEquals(20000.00, $modified->recognized_amount);
        $this->assertEquals(80000.00, $modified->remaining_amount);

        // 2 posted lines preserved, 4 old pending lines cancelled, 8 new pending lines created (Rs. 10,000 each)
        $this->assertEquals(2, $modified->postedLines()->count());
        $this->assertEquals(4, $modified->lines()->where('status', RecognitionLineStatus::CANCELLED->value)->count());
        $this->assertEquals(8, $modified->pendingLines()->count());
        $this->assertEquals(10000.00, $modified->pendingLines()->first()->amount);
        $this->assertEquals('2026-03-01', $modified->pendingLines()->first()->period_start->toDateString());
        $this->assertEquals('2026-10-31', $modified->pendingLines()->get()->last()->period_end->toDateString());

        // Attempting to reduce total_amount below already recognized amount must fail
        $this->expectException(AccountingException::class);
        FinCore::modifyRecognitionSchedule($modified, ['total_amount' => 15000.00]);
    }

    public function test_early_termination_with_refund_settlement(): void
    {
        $schedule = FinCore::createRecognitionSchedule([
            'name'                => 'Annual Support Contract',
            'type'                => RecognitionType::DEFERRED_REVENUE->value,
            'method'              => RecognitionMethod::STRAIGHT_LINE->value,
            'deferred_account_id' => $this->deferredRevenueAccount->id,
            'pnl_account_id'      => $this->subscriptionRevenueAccount->id,
            'total_amount'        => 120000.00,
            'start_date'          => '2026-01-01',
            'end_date'            => '2026-12-31',
        ]);

        // Recognize 2 months (Rs. 20,000), leaving Rs. 100,000 deferred
        FinCore::processDueRecognitions('2026-02-28');

        $termination = FinCore::terminateRecognitionSchedule(
            schedule: $schedule,
            terminationDate: '2026-03-01',
            reason: 'Customer cancelled with pro-rata refund',
            accelerateRemaining: false,
            refundAccountId: $this->bankAccount->id
        );

        $this->assertEquals(10, $termination['cancelled_lines_count']);
        $this->assertEquals(100000.00, $termination['remaining_amount_handled']);
        $this->assertNotNull($termination['settlement_entry']);

        // Refund entry: Debit Deferred Revenue 100,000, Credit Bank 100,000
        $entry = $termination['settlement_entry'];
        $this->assertEquals($this->deferredRevenueAccount->id, $entry->lines->firstWhere('type', 'debit')->account_id);
        $this->assertEquals($this->bankAccount->id, $entry->lines->firstWhere('type', 'credit')->account_id);
        $this->assertEquals(100000.00, (float) $entry->getDebitSum());

        $this->assertEquals(RecognitionScheduleStatus::TERMINATED, $termination['schedule']->status);
        $this->assertEquals(0.00, $termination['schedule']->remaining_amount);

        // Terminated schedules must not post anything on future runs
        $futureRun = FinCore::processDueRecognitions('2026-12-31');
        $this->assertEquals(0, $futureRun['processed_count']);
    }

    public function test_early_termination_with_accelerated_recognition(): void
    {
        $schedule = FinCore::createRecognitionSchedule([
            'name'                => 'Non-Refundable Annual License',
            'type'                => RecognitionType::DEFERRED_REVENUE->value,
            'method'              => RecognitionMethod::STRAIGHT_LINE->value,
            'deferred_account_id' => $this->deferredRevenueAccount->id,
            'pnl_account_id'      => $this->subscriptionRevenueAccount->id,
            'total_amount'        => 60000.00,
            'start_date'          => '2026-01-01',
            'end_date'            => '2026-06-30',
        ]);

        FinCore::processDueRecognitions('2026-01-31'); // Rs. 10,000 recognized

        $termination = FinCore::terminateRecognitionSchedule(
            schedule: $schedule,
            terminationDate: '2026-02-10',
            reason: 'Non-refundable contract buyout',
            accelerateRemaining: true
        );

        $this->assertEquals(5, $termination['cancelled_lines_count']);
        $this->assertEquals(50000.00, $termination['remaining_amount_handled']);
        $this->assertEquals(60000.00, $termination['schedule']->recognized_amount);
        $this->assertEquals(0.00, $termination['schedule']->remaining_amount);

        $pnl = FinCore::getIncomeStatement('2026-01-01', '2026-02-28');
        $this->assertEquals(60000.00, $pnl['revenue']['total']);
    }

    public function test_closed_fiscal_period_blocks_recognition_posting_and_rolls_back(): void
    {
        $fy = FiscalYear::create([
            'name'       => 'FY 2026',
            'start_date' => '2026-01-01',
            'end_date'   => '2026-12-31',
            'is_closed'  => false,
        ]);

        FiscalPeriod::create([
            'fiscal_year_id' => $fy->id,
            'name'           => 'Jan 2026',
            'start_date'     => '2026-01-01',
            'end_date'       => '2026-01-31',
            'is_closed'      => true,
        ]);

        $schedule = FinCore::createRecognitionSchedule([
            'name'                => 'Locked Period Test',
            'type'                => RecognitionType::DEFERRED_REVENUE->value,
            'method'              => RecognitionMethod::STRAIGHT_LINE->value,
            'deferred_account_id' => $this->deferredRevenueAccount->id,
            'pnl_account_id'      => $this->subscriptionRevenueAccount->id,
            'total_amount'        => 30000.00,
            'start_date'          => '2026-01-01',
            'end_date'            => '2026-03-31',
        ]);

        try {
            FinCore::processDueRecognitions('2026-01-31');
            $this->fail('Expected AccountingException for closed fiscal period.');
        } catch (AccountingException $e) {
            $this->assertStringContainsString('closed', strtolower($e->getMessage()));
        }

        // Line must remain pending after rollback
        $schedule->refresh();
        $this->assertEquals(0.00, $schedule->recognized_amount);
        $this->assertEquals(3, $schedule->pendingLines()->count());
    }

    public function test_waterfall_forecast_report_and_artisan_command(): void
    {
        FinCore::createRecognitionSchedule([
            'name'                => 'Colombo SaaS Contract',
            'type'                => RecognitionType::DEFERRED_REVENUE->value,
            'method'              => RecognitionMethod::STRAIGHT_LINE->value,
            'deferred_account_id' => $this->deferredRevenueAccount->id,
            'pnl_account_id'      => $this->subscriptionRevenueAccount->id,
            'total_amount'        => 40000.00,
            'start_date'          => '2026-01-01',
            'end_date'            => '2026-04-30',
            'sbu_code'            => 'COLOMBO_SBU',
        ]);

        // Run via Artisan CLI for Jan & Feb
        $this->artisan('fincore:process-recognition', ['--date' => '2026-02-28'])
            ->assertExitCode(0);

        $waterfall = FinCore::getRecognitionWaterfall(
            startDate: '2026-01-01',
            endDate: '2026-04-30',
            type: RecognitionType::DEFERRED_REVENUE->value,
            sbuCode: 'COLOMBO_SBU'
        );

        $this->assertEquals(20000.00, $waterfall['total_posted']);
        $this->assertEquals(20000.00, $waterfall['total_pending']);
        $this->assertEquals(40000.00, $waterfall['total_scheduled']);
        $this->assertEquals(10000.00, $waterfall['months']['2026-01']['posted']);
        $this->assertEquals(0.00, $waterfall['months']['2026-01']['pending']);
        $this->assertEquals(0.00, $waterfall['months']['2026-03']['posted']);
        $this->assertEquals(10000.00, $waterfall['months']['2026-03']['pending']);
    }
}
