<?php

namespace Nml\FinCore\Tests\Unit;

use Illuminate\Support\Facades\DB;
use Nml\FinCore\Enums\AccountType;
use Nml\FinCore\Facades\FinCore;
use Nml\FinCore\Models\Account;
use Nml\FinCore\Tests\TestCase;

class LedgerIntegrityTest extends TestCase
{
    public function test_hash_chain_verifies_valid_ledger_and_detects_direct_sql_tampering(): void
    {
        $bank = Account::create(['code' => '1100', 'name' => 'Bank', 'type' => AccountType::ASSET->value, 'subtype' => 'bank']);
        $sales = Account::create(['code' => '4000', 'name' => 'Sales', 'type' => AccountType::REVENUE->value, 'subtype' => 'operating_revenue']);

        $e1 = FinCore::createJournalEntry(['date' => '2026-06-01', 'lines' => [
            ['account_id' => $bank->id, 'type' => 'debit', 'amount' => 10000.00],
            ['account_id' => $sales->id, 'type' => 'credit', 'amount' => 10000.00],
        ]]);
        $e1->post();

        $e2 = FinCore::createJournalEntry(['date' => '2026-06-02', 'lines' => [
            ['account_id' => $bank->id, 'type' => 'debit', 'amount' => 25000.00],
            ['account_id' => $sales->id, 'type' => 'credit', 'amount' => 25000.00],
        ]]);
        $e2->post();

        $e1->refresh();
        $e2->refresh();

        $this->assertEquals(1, $e1->chain_sequence);
        $this->assertEquals(2, $e2->chain_sequence);
        $this->assertEquals($e1->entry_hash, $e2->previous_hash);

        // Intact chain passes both API and Artisan CLI
        $ok = FinCore::verifyLedgerIntegrity();
        $this->assertTrue($ok['is_valid']);
        $this->assertEquals(2, $ok['checked_count']);
        $this->artisan('fincore:verify-ledger-integrity')->assertExitCode(0);

        // Simulate silent direct SQL tampering on e1's line amount
        $prefix = config('accounting.table_prefix', 'fincore_');
        DB::table($prefix . 'journal_entry_lines')
            ->where('journal_entry_id', $e1->id)
            ->update(['amount' => 99999.00]);

        $tampered = FinCore::verifyLedgerIntegrity();
        $this->assertFalse($tampered['is_valid']);
        $this->assertNotEmpty($tampered['violations']);
        $this->artisan('fincore:verify-ledger-integrity')->assertExitCode(1);
    }
}
