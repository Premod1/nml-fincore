<?php

namespace Nml\FinCore\Tests\Unit;

use Nml\FinCore\Enums\AccountType;
use Nml\FinCore\Facades\FinCore;
use Nml\FinCore\Models\Account;
use Nml\FinCore\Tests\TestCase;

class LedgerTaggingTest extends TestCase
{
    public function test_custom_key_value_tags_trial_balance_and_summary_report(): void
    {
        $bank = Account::create(['code' => '1100', 'name' => 'Bank', 'type' => AccountType::ASSET->value, 'subtype' => 'bank']);
        $sales = Account::create(['code' => '4000', 'name' => 'Sales', 'type' => AccountType::REVENUE->value, 'subtype' => 'operating_revenue']);
        $ads = Account::create(['code' => '5100', 'name' => 'Ad Spend', 'type' => AccountType::EXPENSE->value, 'subtype' => 'operating_expense']);

        // Campaign: summer_sale revenue 200k, ad spend 50k
        FinCore::createJournalEntry([
            'date'  => '2026-06-10',
            'lines' => [
                ['account_id' => $bank->id, 'type' => 'debit', 'amount' => 200000.00],
                ['account_id' => $sales->id, 'type' => 'credit', 'amount' => 200000.00, 'tags' => ['campaign' => 'summer_sale', 'channel' => 'fb']],
            ],
        ])->post();

        FinCore::createJournalEntry([
            'date'  => '2026-06-12',
            'lines' => [
                ['account_id' => $ads->id, 'type' => 'debit', 'amount' => 50000.00, 'tags' => ['campaign' => 'summer_sale', 'channel' => 'fb']],
                ['account_id' => $bank->id, 'type' => 'credit', 'amount' => 50000.00],
            ],
        ])->post();

        // Campaign: winter_sale revenue 90k
        FinCore::createJournalEntry([
            'date'  => '2026-06-15',
            'lines' => [
                ['account_id' => $bank->id, 'type' => 'debit', 'amount' => 90000.00],
                ['account_id' => $sales->id, 'type' => 'credit', 'amount' => 90000.00, 'tags' => ['campaign' => 'winter_sale', 'channel' => 'google']],
            ],
        ])->post();

        $tb = FinCore::getTagTrialBalance(['campaign' => 'summer_sale', 'channel' => 'fb'], '2026-06-01', '2026-06-30');
        $this->assertEquals(50000.00, $tb['total_debits']);
        $this->assertEquals(200000.00, $tb['total_credits']);

        $summary = FinCore::getTagSummaryReport('campaign', '2026-06-01', '2026-06-30');
        $this->assertEquals(150000.00, $summary['groups']['summer_sale']['net_income']);
        $this->assertEquals(90000.00, $summary['groups']['winter_sale']['net_income']);
    }
}
