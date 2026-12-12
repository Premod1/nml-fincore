<?php

namespace Nml\FinCore\Tests\Unit;

use Nml\FinCore\Enums\AccountType;
use Nml\FinCore\Facades\FinCore;
use Nml\FinCore\Models\Account;
use Nml\FinCore\Models\FixedAsset;
use Nml\FinCore\Tests\TestCase;

class FixedAssetLifecycleTest extends TestCase
{
    protected Account $bankAccount;
    protected Account $assetAccount;
    protected Account $accumDepAccount;
    protected Account $depExpAccount;
    protected Account $gainLossAccount;
    protected Account $revalSurplusAccount;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bankAccount = Account::create(['code' => '1010', 'name' => 'Bank', 'type' => AccountType::ASSET->value, 'subtype' => 'bank']);
        $this->assetAccount = Account::create(['code' => '1500', 'name' => 'Vehicles', 'type' => AccountType::ASSET->value, 'subtype' => 'fixed_asset']);
        $this->accumDepAccount = Account::create(['code' => '1550', 'name' => 'Accumulated Depreciation', 'type' => AccountType::ASSET->value, 'subtype' => 'contra_asset']);
        $this->revalSurplusAccount = Account::create(['code' => '3200', 'name' => 'Revaluation Surplus Reserve', 'type' => AccountType::EQUITY->value, 'subtype' => 'equity']);
        $this->depExpAccount = Account::create(['code' => '6500', 'name' => 'Depreciation Expense', 'type' => AccountType::EXPENSE->value, 'subtype' => 'operating_expense']);
        $this->gainLossAccount = Account::create(['code' => '4800', 'name' => 'Gain/Loss on Asset Disposal', 'type' => AccountType::REVENUE->value, 'subtype' => 'other_income']);
    }

    public function test_asset_disposal_calculates_gain_and_clears_accumulated_depreciation(): void
    {
        $asset = FixedAsset::create([
            'name'                                => 'Delivery Van',
            'code'                                => 'FA-VAN-10',
            'purchase_date'                       => '2026-01-01',
            'purchase_cost'                       => 120000.00,
            'salvage_value'                       => 0.00,
            'useful_life_years'                   => 5,
            'depreciation_method'                 => 'straight_line',
            'depreciation_rate'                   => 20.0, // 2,000/mo
            'asset_account_id'                    => $this->assetAccount->id,
            'accumulated_depreciation_account_id' => $this->accumDepAccount->id,
            'depreciation_expense_account_id'     => $this->depExpAccount->id,
            'status'                              => 'active',
        ]);

        // Post 2 months depreciation = 4,000 -> NBV = 116,000
        FinCore::postDepreciationForAsset($asset->id, '2026-01-31');
        FinCore::postDepreciationForAsset($asset->id, '2026-02-28');

        // Sell for 130,000 -> Gain = 14,000
        $res = FinCore::disposeFixedAsset($asset->id, '2026-03-05', 130000.00, $this->bankAccount->id, $this->gainLossAccount->id);

        $this->assertEquals(116000.00, $res['net_book_value']);
        $this->assertEquals(14000.00, $res['gain_loss']);
        $this->assertEquals('disposed', $res['asset']->status);
        $this->assertEquals(134000.00, $res['journal_entry']->getDebitSum());
        $this->assertEquals(134000.00, $res['journal_entry']->getCreditSum());
    }

    public function test_partial_impairment_and_full_scrap_write_off(): void
    {
        $asset = FixedAsset::create([
            'name'                                => 'Forklift',
            'code'                                => 'FA-FORK-01',
            'purchase_date'                       => '2026-01-01',
            'purchase_cost'                       => 100000.00,
            'salvage_value'                       => 0.00,
            'useful_life_years'                   => 5,
            'depreciation_method'                 => 'straight_line',
            'depreciation_rate'                   => 20.0,
            'asset_account_id'                    => $this->assetAccount->id,
            'accumulated_depreciation_account_id' => $this->accumDepAccount->id,
            'depreciation_expense_account_id'     => $this->depExpAccount->id,
            'status'                              => 'active',
        ]);

        // Partial impairment of 25,000 -> cost becomes 75,000, remains active
        $partial = FinCore::writeOffFixedAsset($asset->id, '2026-02-01', $this->depExpAccount->id, 25000.00, 'Engine damage');
        $this->assertFalse($partial['is_full_scrap']);
        $this->assertEquals(75000.00, $partial['asset']->purchase_cost);
        $this->assertEquals('active', $partial['asset']->status);

        // Full scrap of remaining 75,000 -> status becomes written_off
        $scrap = FinCore::writeOffFixedAsset($asset->id, '2026-03-01', $this->depExpAccount->id, null, 'Total loss');
        $this->assertTrue($scrap['is_full_scrap']);
        $this->assertEquals(75000.00, $scrap['write_off_amount']);
        $this->assertEquals('written_off', $scrap['asset']->status);
    }

    public function test_ias16_upward_and_downward_asset_revaluation(): void
    {
        $asset = FixedAsset::create([
            'name'                                => 'Office Building',
            'code'                                => 'FA-BLDG-01',
            'purchase_date'                       => '2026-01-01',
            'purchase_cost'                       => 500000.00,
            'salvage_value'                       => 0.00,
            'useful_life_years'                   => 20,
            'depreciation_method'                 => 'straight_line',
            'depreciation_rate'                   => 5.0,
            'asset_account_id'                    => $this->assetAccount->id,
            'accumulated_depreciation_account_id' => $this->accumDepAccount->id,
            'depreciation_expense_account_id'     => $this->depExpAccount->id,
            'status'                              => 'active',
        ]);

        // Upward revaluation from 500k -> 650k (+150k to Revaluation Surplus Equity)
        $up = FinCore::revalueFixedAsset($asset->id, '2026-06-30', 650000.00, $this->revalSurplusAccount->id, $this->depExpAccount->id);
        $this->assertEquals(150000.00, $up['revaluation_delta']);
        $this->assertEquals(650000.00, $up['asset']->purchase_cost);
        $this->assertEquals(150000.00, $up['asset']->revaluation_surplus);

        // Downward revaluation from 650k -> 450k (-200k: absorbs 150k surplus + 50k P&L loss)
        $down = FinCore::revalueFixedAsset($asset->id, '2026-12-31', 450000.00, $this->revalSurplusAccount->id, $this->depExpAccount->id);
        $this->assertEquals(-200000.00, $down['revaluation_delta']);
        $this->assertEquals(450000.00, $down['asset']->purchase_cost);
        $this->assertEquals(0.00, $down['asset']->revaluation_surplus);
        $this->assertEquals(200000.00, $down['journal_entry']->getDebitSum());
    }
}
