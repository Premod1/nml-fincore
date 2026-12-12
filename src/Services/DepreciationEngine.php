<?php

namespace Nml\FinCore\Services;

use Illuminate\Support\Facades\DB;
use Nml\FinCore\Enums\JvType;
use Nml\FinCore\Exceptions\AccountingException;
use Nml\FinCore\Facades\FinCore;
use Nml\FinCore\Models\FixedAsset;
use Nml\FinCore\Models\DepreciationLog;
use Nml\FinCore\Models\JournalEntry;

class DepreciationEngine
{
    /**
     * Calculate depreciation amount for a specific asset for one month (or activity units).
     *
     * Supports: straight_line, reducing_balance, double_declining_balance (ddb),
     * sum_of_years_digits (syd), and units_of_production.
     * Conventions: full_month (default), half_year, mid_month.
     */
    public function calculateMonthlyDepreciation(FixedAsset $asset, string $date, ?float $unitsProduced = null): float
    {
        $targetDate = \Carbon\Carbon::parse($date);
        $purchaseDate = $asset->purchase_date ? \Carbon\Carbon::parse($asset->purchase_date) : $targetDate;

        // Get accumulated depreciation logged so far from posted entries
        $accumulated = (float) DepreciationLog::where('fixed_asset_id', $asset->id)
            ->whereHas('journalEntry', function ($query) {
                $query->where('status', \Nml\FinCore\Enums\JvStatus::POSTED);
            })
            ->sum('amount');

        $depreciableLimit = $asset->purchase_cost - $asset->salvage_value;
        $remainingDepreciable = $depreciableLimit - $accumulated;

        if ($remainingDepreciable <= 0.005) {
            return 0.0;
        }

        $monthlyAmount = 0.0;
        $method = strtolower((string) $asset->depreciation_method);
        $usefulLife = max(1, (int) $asset->useful_life_years);

        if ($method === 'straight_line') {
            $rate = $asset->depreciation_rate > 0 ? ($asset->depreciation_rate / 100) : (1 / $usefulLife);
            $monthlyAmount = ($depreciableLimit * $rate) / 12;
        } elseif ($method === 'reducing_balance' || $method === 'declining_balance') {
            $bookValue = $asset->purchase_cost - $accumulated;
            $rate = $asset->depreciation_rate > 0 ? ($asset->depreciation_rate / 100) : (1 / $usefulLife);
            $monthlyAmount = ($bookValue * $rate) / 12;
        } elseif ($method === 'double_declining_balance' || $method === 'ddb') {
            $bookValue = $asset->purchase_cost - $accumulated;
            $annualRate = 2.0 / $usefulLife;
            $monthlyAmount = ($bookValue * $annualRate) / 12;
        } elseif ($method === 'sum_of_years_digits' || $method === 'syd') {
            $syd = ($usefulLife * ($usefulLife + 1)) / 2;
            $elapsedMonths = max(0, ($targetDate->year - $purchaseDate->year) * 12 + ($targetDate->month - $purchaseDate->month));
            $yearOfLife = (int) floor($elapsedMonths / 12) + 1;
            $remainingYears = max(0, $usefulLife - $yearOfLife + 1);
            if ($remainingYears > 0) {
                $annualAmount = $depreciableLimit * ($remainingYears / $syd);
                $monthlyAmount = $annualAmount / 12;
            }
        } elseif ($method === 'units_of_production') {
            $totalUnits = (float) ($asset->total_estimated_units ?? 0);
            if ($totalUnits <= 0 || $unitsProduced === null || $unitsProduced <= 0) {
                return 0.0;
            }
            $monthlyAmount = $depreciableLimit * ($unitsProduced / $totalUnits);
        }

        // Apply depreciation conventions (does not apply to units_of_production)
        if ($method !== 'units_of_production') {
            $convention = strtolower((string) ($asset->depreciation_convention ?? 'full_month'));
            if ($convention === 'half_year' && $targetDate->year === $purchaseDate->year) {
                $monthlyAmount *= 0.5;
            } elseif ($convention === 'mid_month' && $targetDate->year === $purchaseDate->year && $targetDate->month === $purchaseDate->month) {
                $monthlyAmount *= 0.5;
            }
        }

        if ($monthlyAmount > $remainingDepreciable) {
            $monthlyAmount = $remainingDepreciable;
        }

        return round($monthlyAmount, 2);
    }

    /**
     * Calculate and post depreciation for a single asset.
     */
    public function postDepreciationForAsset(int $assetId, string $date, ?float $unitsProduced = null): ?JournalEntry
    {
        return DB::transaction(function () use ($assetId, $date, $unitsProduced) {
            $asset = FixedAsset::findOrFail($assetId);
            $year = date('Y', strtotime($date));
            $month = date('m', strtotime($date));

            // Check if already posted in this calendar month
            $exists = DepreciationLog::where('fixed_asset_id', $asset->id)
                ->whereYear('depreciation_date', $year)
                ->whereMonth('depreciation_date', $month)
                ->whereHas('journalEntry', function ($query) {
                    $query->where('status', \Nml\FinCore\Enums\JvStatus::POSTED);
                })
                ->exists();

            if ($exists) {
                throw new AccountingException("Depreciation already posted for asset {$asset->code} in {$year}-{$month}.");
            }

            $amount = $this->calculateMonthlyDepreciation($asset, $date, $unitsProduced);

            if ($amount <= 0.01) {
                return null;
            }

            // Create double-entry journal entry
            $entry = FinCore::createJournalEntry([
                'date' => $date,
                'reference' => 'DEP-' . $asset->code . '-' . $year . $month,
                'type' => JvType::ADJUSTMENT->value,
                'description' => "Monthly depreciation ({$asset->depreciation_method}) for Fixed Asset: {$asset->name} ({$asset->code})",
                'lines' => [
                    [
                        'account_id' => $asset->depreciation_expense_account_id,
                        'type' => 'debit',
                        'amount' => $amount,
                        'description' => "Depreciation expense - " . $asset->code,
                    ],
                    [
                        'account_id' => $asset->accumulated_depreciation_account_id,
                        'type' => 'credit',
                        'amount' => $amount,
                        'description' => "Accumulated depreciation - " . $asset->code,
                    ]
                ]
            ]);

            $entry->post();

            if ($unitsProduced !== null && $unitsProduced > 0) {
                $asset->increment('units_used', $unitsProduced);
            }

            // Log depreciation run
            DepreciationLog::create([
                'fixed_asset_id' => $asset->id,
                'journal_entry_id' => $entry->id,
                'depreciation_date' => $date,
                'amount' => $amount,
            ]);

            return $entry;
        });
    }

    /**
     * Post depreciation for all active fixed assets.
     */
    public function postDepreciationForAllActiveAssets(string $date): array
    {
        $assets = FixedAsset::where('status', 'active')->get();
        $postedEntries = [];

        foreach ($assets as $asset) {
            try {
                $entry = $this->postDepreciationForAsset($asset->id, $date);
                if ($entry) {
                    $postedEntries[$asset->code] = [
                        'status' => 'success',
                        'amount' => $entry->lines()->where('type', 'debit')->first()->amount,
                        'journal_entry_id' => $entry->id,
                    ];
                } else {
                    $postedEntries[$asset->code] = [
                        'status' => 'skipped',
                        'reason' => 'Asset fully depreciated',
                    ];
                }
            } catch (\Exception $e) {
                $postedEntries[$asset->code] = [
                    'status' => 'failed',
                    'reason' => $e->getMessage(),
                ];
            }
        }

        return $postedEntries;
    }
}
