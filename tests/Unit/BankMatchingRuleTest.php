<?php

namespace Nml\FinCore\Tests\Unit;

use Nml\FinCore\Enums\AccountType;
use Nml\FinCore\Facades\FinCore;
use Nml\FinCore\Models\Account;
use Nml\FinCore\Tests\TestCase;

class BankMatchingRuleTest extends TestCase
{
    public function test_rule_based_matching_scores_confidence_and_auto_clears(): void
    {
        $bank = Account::create(['code' => '1100', 'name' => 'Bank', 'type' => AccountType::ASSET->value, 'subtype' => 'bank']);
        $sales = Account::create(['code' => '4000', 'name' => 'Sales', 'type' => AccountType::REVENUE->value, 'subtype' => 'operating_revenue']);

        // Post ledger deposit
        FinCore::createJournalEntry([
            'date'      => '2026-06-10',
            'reference' => 'CHK-8891',
            'lines'     => [
                ['account_id' => $bank->id, 'type' => 'debit', 'amount' => 45000.00],
                ['account_id' => $sales->id, 'type' => 'credit', 'amount' => 45000.00],
            ],
        ])->post();

        // Create matching rule with regex + tolerance + date window
        FinCore::createBankMatchingRule([
            'name'             => 'Customer Wire & Check Rule',
            'priority'         => 1,
            'match_reference'  => true,
            'amount_tolerance' => 0.05,
            'date_window_days' => 3,
            'narration_regex'  => '/ACME\s+CORP/i',
            'min_confidence'   => 75,
        ]);

        // Import matching OFX statement line (1 day later)
        $ofx = "<STMTTRN><TRNTYPE>CREDIT<DTPOSTED>20260611120000<TRNAMT>45000.00<FITID>F1<CHECKNUM>CHK-8891<NAME>ACME CORP PAYMENT</STMTTRN>";
        FinCore::importBankStatement($bank->id, $ofx, 'ofx');

        $recon = FinCore::createReconciliation($bank->id, '2026-06-30', 0.00, 45000.00);
        $res = FinCore::matchBankReconciliationByRules($recon->id, autoClear: true, minConfidence: 75);

        $this->assertEquals(1, $res['matched_count']);
        $this->assertEquals(0, $res['unmatched_count']);
        $this->assertGreaterThanOrEqual(90, $res['matches'][0]['confidence']);
        $this->assertTrue($res['matches'][0]['cleared']);
    }
}
