<?php

namespace Nml\FinCore\Tests\Unit;

use Nml\FinCore\Enums\AccountType;
use Nml\FinCore\Exceptions\AccountingException;
use Nml\FinCore\Facades\FinCore;
use Nml\FinCore\Models\Account;
use Nml\FinCore\Tests\TestCase;

class AccountTreeTest extends TestCase
{
    public function test_nested_coa_tree_rollup_and_safe_reparenting(): void
    {
        $rootAssets = Account::create(['code' => '1000', 'name' => 'Assets', 'type' => AccountType::ASSET->value, 'subtype' => 'asset']);
        $currentAssets = Account::create(['code' => '1100', 'name' => 'Current Assets', 'type' => AccountType::ASSET->value, 'subtype' => 'current_asset', 'parent_id' => $rootAssets->id]);
        $bankA = Account::create(['code' => '1110', 'name' => 'Bank A', 'type' => AccountType::ASSET->value, 'subtype' => 'bank', 'parent_id' => $currentAssets->id]);
        $bankB = Account::create(['code' => '1120', 'name' => 'Bank B', 'type' => AccountType::ASSET->value, 'subtype' => 'bank', 'parent_id' => $currentAssets->id]);
        $equity = Account::create(['code' => '3000', 'name' => 'Capital', 'type' => AccountType::EQUITY->value, 'subtype' => 'equity']);

        FinCore::createJournalEntry(['date' => '2026-06-01', 'lines' => [
            ['account_id' => $bankA->id, 'type' => 'debit', 'amount' => 40000.00],
            ['account_id' => $bankB->id, 'type' => 'debit', 'amount' => 60000.00],
            ['account_id' => $equity->id, 'type' => 'credit', 'amount' => 100000.00],
        ]])->post();

        $tree = FinCore::getAccountTree(asOfDate: '2026-06-30', type: 'asset');
        $this->assertCount(1, $tree);
        $this->assertEquals(0, $tree[0]['depth']);
        $this->assertEquals(100000.00, $tree[0]['rollup_balance']);
        $this->assertEquals(1, $tree[0]['children'][0]['depth']);
        $this->assertEquals(100000.00, $tree[0]['children'][0]['rollup_balance']);

        // Circular reference check: cannot move rootAssets under bankA
        try {
            FinCore::reparentAccount($rootAssets->id, $bankA->id);
            $this->fail('Expected AccountingException on circular reference.');
        } catch (AccountingException $e) {
            $this->assertStringContainsString('Circular reference', $e->getMessage());
        }

        // Cross-type check: cannot move bankA (Asset) under equity (Equity)
        try {
            FinCore::reparentAccount($bankA->id, $equity->id);
            $this->fail('Expected AccountingException on type mismatch.');
        } catch (AccountingException $e) {
            $this->assertStringContainsString('types must match', $e->getMessage());
        }

        // Safe re-parenting: move bankB directly under rootAssets
        $moved = FinCore::reparentAccount($bankB->id, $rootAssets->id);
        $this->assertEquals($rootAssets->id, $moved->parent_id);
    }
}
