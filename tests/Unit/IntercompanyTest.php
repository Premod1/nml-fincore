<?php

namespace Nml\FinCore\Tests\Unit;

use Nml\FinCore\Enums\AccountType;
use Nml\FinCore\Exceptions\AccountingException;
use Nml\FinCore\Facades\FinCore;
use Nml\FinCore\Models\Account;
use Nml\FinCore\Tests\TestCase;

class IntercompanyTest extends TestCase
{
    protected Account $bankAccount;
    protected Account $dueFromAccount;
    protected Account $dueToAccount;
    protected Account $externalRevenueAccount;
    protected Account $icRevenueAccount;
    protected Account $icExpenseAccount;
    protected Account $equityAccount;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bankAccount = Account::create(['code' => '1010', 'name' => 'Bank', 'type' => AccountType::ASSET->value, 'subtype' => 'bank']);
        $this->dueFromAccount = Account::create(['code' => '1250', 'name' => 'Intercompany Due From', 'type' => AccountType::ASSET->value, 'subtype' => 'current_asset']);
        $this->dueToAccount = Account::create(['code' => '2250', 'name' => 'Intercompany Due To', 'type' => AccountType::LIABILITY->value, 'subtype' => 'current_liability']);
        $this->equityAccount = Account::create(['code' => '3000', 'name' => 'Share Capital', 'type' => AccountType::EQUITY->value, 'subtype' => 'equity']);
        $this->externalRevenueAccount = Account::create(['code' => '4000', 'name' => 'External Sales', 'type' => AccountType::REVENUE->value, 'subtype' => 'operating_revenue']);
        $this->icRevenueAccount = Account::create(['code' => '4500', 'name' => 'Intercompany Management Fee Income', 'type' => AccountType::REVENUE->value, 'subtype' => 'operating_revenue']);
        $this->icExpenseAccount = Account::create(['code' => '5500', 'name' => 'Intercompany Management Fee Expense', 'type' => AccountType::EXPENSE->value, 'subtype' => 'operating_expense']);
    }

    public function test_reciprocal_intercompany_entries_and_consolidated_eliminations(): void
    {
        FinCore::createLegalEntity(['code' => 'HQ_LK', 'name' => 'NML Holdings (LK)', 'functional_currency' => 'LKR', 'sbu_code' => 'HQ_LK']);
        FinCore::createLegalEntity(['code' => 'SUB_LK', 'name' => 'NML Retail (LK)', 'functional_currency' => 'LKR', 'sbu_code' => 'SUB_LK']);

        // External sales in SUB_LK: Rs. 500,000
        $ext = FinCore::createJournalEntry([
            'date'     => '2026-04-10',
            'sbu_code' => 'SUB_LK',
            'lines'    => [
                ['account_id' => $this->bankAccount->id, 'type' => 'debit', 'amount' => 500000.00],
                ['account_id' => $this->externalRevenueAccount->id, 'type' => 'credit', 'amount' => 500000.00],
            ],
        ]);
        $ext->post();

        // Intercompany Management Fee: HQ_LK bills SUB_LK Rs. 100,000
        $ic = FinCore::recordIntercompanyTransaction([
            'date'                      => '2026-04-20',
            'source_entity'             => 'HQ_LK',
            'target_entity'             => 'SUB_LK',
            'transaction_type'          => 'revenue_expense',
            'amount'                    => 100000.00,
            'due_from_account_id'       => $this->dueFromAccount->id,
            'due_to_account_id'         => $this->dueToAccount->id,
            'source_counter_account_id' => $this->icRevenueAccount->id,
            'target_counter_account_id' => $this->icExpenseAccount->id,
            'description'               => 'April group management fee',
        ]);

        $this->assertNotNull($ic->source_journal_entry_id);
        $this->assertNotNull($ic->target_journal_entry_id);
        $this->assertEquals('HQ_LK', $ic->sourceJournalEntry->sbu_code);
        $this->assertEquals('SUB_LK', $ic->targetJournalEntry->sbu_code);

        // Consolidated Income Statement: gross rev = 600k (500k + 100k), gross exp = 100k -> after elimination: rev = 500k, exp = 0, net = 500k
        $conPnl = FinCore::getConsolidatedIncomeStatement(
            entityCodes: ['HQ_LK', 'SUB_LK'],
            startDate: '2026-04-01',
            endDate: '2026-04-30',
            reportingCurrency: 'LKR'
        );

        $this->assertEquals(600000.00, $conPnl['gross_totals']['revenue']);
        $this->assertEquals(100000.00, $conPnl['gross_totals']['expenses']);
        $this->assertEquals(100000.00, $conPnl['eliminations']['revenue']);
        $this->assertEquals(100000.00, $conPnl['eliminations']['expenses']);
        $this->assertEquals(500000.00, $conPnl['consolidated']['revenue']);
        $this->assertEquals(0.00, $conPnl['consolidated']['expenses']);
        $this->assertEquals(500000.00, $conPnl['consolidated']['net_income']);

        // Consolidated Balance Sheet: gross assets = 600k (500k Bank + 100k Due From), gross liab = 100k (Due To)
        // After elimination: assets = 500k, liabilities = 0, equity = 500k (balanced!)
        $conBs = FinCore::getConsolidatedBalanceSheet(
            entityCodes: ['HQ_LK', 'SUB_LK'],
            asOfDate: '2026-04-30',
            reportingCurrency: 'LKR'
        );

        $this->assertEquals(600000.00, $conBs['gross_totals']['assets']);
        $this->assertEquals(100000.00, $conBs['gross_totals']['liabilities']);
        $this->assertEquals(100000.00, $conBs['eliminations']['due_from_assets']);
        $this->assertEquals(100000.00, $conBs['eliminations']['due_to_liabilities']);
        $this->assertEquals(500000.00, $conBs['consolidated']['assets']);
        $this->assertEquals(0.00, $conBs['consolidated']['liabilities']);
        $this->assertTrue($conBs['consolidated']['is_balanced']);
    }

    public function test_multi_currency_consolidation_harmonizes_entity_currencies(): void
    {
        FinCore::createLegalEntity(['code' => 'LK_CO', 'name' => 'Sri Lanka Co', 'functional_currency' => 'LKR', 'sbu_code' => 'LK_CO']);
        FinCore::createLegalEntity(['code' => 'US_CO', 'name' => 'US Subsidiary', 'functional_currency' => 'USD', 'sbu_code' => 'US_CO']);

        // LK_CO earns 300,000 LKR
        $e1 = FinCore::createJournalEntry([
            'date'     => '2026-05-01',
            'sbu_code' => 'LK_CO',
            'lines'    => [
                ['account_id' => $this->bankAccount->id, 'type' => 'debit', 'amount' => 300000.00],
                ['account_id' => $this->externalRevenueAccount->id, 'type' => 'credit', 'amount' => 300000.00],
            ],
        ]);
        $e1->post();

        // US_CO earns 1,000 USD (stored in US_CO's ledger as 1000)
        $e2 = FinCore::createJournalEntry([
            'date'     => '2026-05-01',
            'sbu_code' => 'US_CO',
            'lines'    => [
                ['account_id' => $this->bankAccount->id, 'type' => 'debit', 'amount' => 1000.00],
                ['account_id' => $this->externalRevenueAccount->id, 'type' => 'credit', 'amount' => 1000.00],
            ],
        ]);
        $e2->post();

        // Consolidate in LKR at 1 USD = 300 LKR -> Total = 300,000 + 300,000 = 600,000 LKR
        $conPnl = FinCore::getConsolidatedIncomeStatement(
            entityCodes: ['LK_CO', 'US_CO'],
            startDate: '2026-05-01',
            endDate: '2026-05-31',
            reportingCurrency: 'LKR',
            exchangeRates: ['USD' => 300.0]
        );

        $this->assertEquals(300000.00, $conPnl['entities']['LK_CO']['revenue']);
        $this->assertEquals(300000.00, $conPnl['entities']['US_CO']['revenue']);
        $this->assertEquals(600000.00, $conPnl['consolidated']['revenue']);
    }

    public function test_same_entity_intercompany_transaction_throws_exception(): void
    {
        FinCore::createLegalEntity(['code' => 'HQ_LK', 'name' => 'HQ', 'sbu_code' => 'HQ_LK']);

        $this->expectException(AccountingException::class);
        FinCore::recordIntercompanyTransaction([
            'source_entity'             => 'HQ_LK',
            'target_entity'             => 'HQ_LK',
            'amount'                    => 1000.00,
            'due_from_account_id'       => $this->dueFromAccount->id,
            'due_to_account_id'         => $this->dueToAccount->id,
            'source_counter_account_id' => $this->icRevenueAccount->id,
            'target_counter_account_id' => $this->icExpenseAccount->id,
        ]);
    }
}
