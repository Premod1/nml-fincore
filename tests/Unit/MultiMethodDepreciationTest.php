<?php

namespace Nml\FinCore\Tests\Unit;

use Nml\FinCore\Enums\AccountType;
use Nml\FinCore\Facades\FinCore;
use Nml\FinCore\Models\Account;
use Nml\FinCore\Models\FixedAsset;
use Nml\FinCore\Tests\TestCase;

class MultiMethodDepreciationTest extends TestCase
{
    protected Account $assetAccount;
    protected Account $accumDepAccount;
    protected Account $depExpAccount;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assetAccount = Account::create(['code' => '1500', 'name' => 'Machinery', 'type' => AccountType::ASSET->value, 'subtype' => 'fixed_asset']);
        $this->accumDepAccount = Account::create(['code' => '1550', 'name' => 'Accumulated Depreciation', 'type' => AccountType::ASSET->value, 'subtype' => 'contra_asset']);
        $this->depExpAccount = Account::create(['code' => '6500', 'name' => 'Depreciation Expense', 'type' => AccountType::EXPENSE->value, 'subtype' => 'operating_expense']);
    }

    public function test_double_declining_balance_method(): void
    {
        // Cost 120,000, Salvage 20,000, Useful Life 5 yrs -> DDB annual rate = 2/5 = 40%
        // Month 1 = 120,000 * 40% / 12 = 4,000.00
        $asset = FixedAsset::create([
            'name'                                => 'CNC Machine',
            'code'                                => 'FA-DDB-01',
            'purchase_date'                       => '2026-01-01',
            'purchase_cost'                       => 120000.00,
            'salvage_value'                       => 20000.00,
            'useful_life_years'                   => 5,
            'depreciation_method'                 => 'double_declining_balance',
            'depreciation_rate'                   => 0,
            'asset_account_id'                    => $this->assetAccount->id,
            'accumulated_depreciation_account_id' => $this->accumDepAccount->id,
            'depreciation_expense_account_id'     => $this->depExpAccount->id,
            'status'                              => 'active',
        ]);

        $m1 = FinCore::calculateMonthlyDepreciation($asset, '2026-01-31');
        $this->assertEquals(4000.00, $m1);

        FinCore::postDepreciationForAsset($asset->id, '2026-01-31');

        // Month 2: book value = 116,000 -> 116,000 * 40% / 12 = 3,866.67
        $m2 = FinCore::calculateMonthlyDepreciation($asset, '2026-02-28');
        $this->assertEquals(3866.67, $m2);
    }

    public function test_sum_of_years_digits_method(): void
    {
        // Cost 160,000, Salvage 10,000 -> Depreciable = 150,000, Life 5 yrs -> SYD = 15
        // Year 1 annual = 150,000 * (5/15) = 50,000 -> monthly = 4,166.67
        // Year 2 annual = 150,000 * (4/15) = 40,000 -> monthly = 3,333.33
        $asset = FixedAsset::create([
            'name'                                => 'Packaging Line',
            'code'                                => 'FA-SYD-01',
            'purchase_date'                       => '2026-01-01',
            'purchase_cost'                       => 160000.00,
            'salvage_value'                       => 10000.00,
            'useful_life_years'                   => 5,
            'depreciation_method'                 => 'sum_of_years_digits',
            'depreciation_rate'                   => 0,
            'asset_account_id'                    => $this->assetAccount->id,
            'accumulated_depreciation_account_id' => $this->accumDepAccount->id,
            'depreciation_expense_account_id'     => $this->depExpAccount->id,
            'status'                              => 'active',
        ]);

        $this->assertEquals(4166.67, FinCore::calculateMonthlyDepreciation($asset, '2026-01-31'));
        $this->assertEquals(3333.33, FinCore::calculateMonthlyDepreciation($asset, '2027-01-31'));
    }

    public function test_units_of_production_method(): void
    {
        // Depreciable = 100,000 across 50,000 total units -> Rs. 2.00/unit
        $asset = FixedAsset::create([
            'name'                                => 'Generator',
            'code'                                => 'FA-UOP-01',
            'purchase_date'                       => '2026-01-01',
            'purchase_cost'                       => 120000.00,
            'salvage_value'                       => 20000.00,
            'useful_life_years'                   => 10,
            'depreciation_method'                 => 'units_of_production',
            'depreciation_rate'                   => 0,
            'total_estimated_units'               => 50000,
            'asset_account_id'                    => $this->assetAccount->id,
            'accumulated_depreciation_account_id' => $this->accumDepAccount->id,
            'depreciation_expense_account_id'     => $this->depExpAccount->id,
            'status'                              => 'active',
        ]);

        $entry = FinCore::postDepreciationForAsset($asset->id, '2026-01-31', unitsProduced: 2500);
        $this->assertNotNull($entry);
        $this->assertEquals(5000.00, $entry->getDebitSum());
        $this->assertEquals(2500.0, $asset->fresh()->units_used);
    }

    public function test_half_year_and_mid_month_conventions(): void
    {
        // Straight line: 120,000 depreciable over 5 yrs (20%) = 2,000/mo full
        $halfYearAsset = FixedAsset::create([
            'name'                                => 'Server Rack',
            'code'                                => 'FA-HY-01',
            'purchase_date'                       => '2026-03-10',
            'purchase_cost'                       => 120000.00,
            'salvage_value'                       => 0.00,
            'useful_life_years'                   => 5,
            'depreciation_method'                 => 'straight_line',
            'depreciation_rate'                   => 20.0,
            'depreciation_convention'             => 'half_year',
            'asset_account_id'                    => $this->assetAccount->id,
            'accumulated_depreciation_account_id' => $this->accumDepAccount->id,
            'depreciation_expense_account_id'     => $this->depExpAccount->id,
            'status'                              => 'active',
        ]);

        // Year 1 (2026) is halved -> 1,000/mo; Year 2 (2027) is full -> 2,000/mo
        $this->assertEquals(1000.00, FinCore::calculateMonthlyDepreciation($halfYearAsset, '2026-06-30'));
        $this->assertEquals(2000.00, FinCore::calculateMonthlyDepreciation($halfYearAsset, '2027-01-31'));

        $midMonthAsset = FixedAsset::create([
            'name'                                => 'Office Laptop',
            'code'                                => 'FA-MM-01',
            'purchase_date'                       => '2026-03-15',
            'purchase_cost'                       => 120000.00,
            'salvage_value'                       => 0.00,
            'useful_life_years'                   => 5,
            'depreciation_method'                 => 'straight_line',
            'depreciation_rate'                   => 20.0,
            'depreciation_convention'             => 'mid_month',
            'asset_account_id'                    => $this->assetAccount->id,
            'accumulated_depreciation_account_id' => $this->accumDepAccount->id,
            'depreciation_expense_account_id'     => $this->depExpAccount->id,
            'status'                              => 'active',
        ]);

        // Purchase month (Mar 2026) halved -> 1,000; April 2026 full -> 2,000
        $this->assertEquals(1000.00, FinCore::calculateMonthlyDepreciation($midMonthAsset, '2026-03-31'));
        $this->assertEquals(2000.00, FinCore::calculateMonthlyDepreciation($midMonthAsset, '2026-04-30'));
    }
}
