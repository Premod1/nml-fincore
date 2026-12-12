<?php

namespace Nml\FinCore\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Nml\FinCore\Enums\JvStatus;
use Nml\FinCore\Enums\JvType;
use Nml\FinCore\Exceptions\AccountingException;
use Nml\FinCore\Models\DepreciationLog;
use Nml\FinCore\Models\FixedAsset;
use Nml\FinCore\Models\JournalEntry;

class FixedAssetLifecycleEngine
{
    /**
     * Dispose (sell) a Fixed Asset, clearing its cost & accumulated depreciation and booking gain/loss.
     *
     * @return array{asset: FixedAsset, journal_entry: JournalEntry, net_book_value: float, proceeds: float, gain_loss: float}
     */
    public function disposeAsset(
        int $assetId,
        string $disposalDate,
        float $proceeds,
        int $proceedsAccountId,
        int $gainLossAccountId,
        ?string $notes = null
    ): array {
        $asset = FixedAsset::findOrFail($assetId);
        if ($asset->status !== 'active') {
            throw new AccountingException("Cannot dispose asset '{$asset->code}' with status '{$asset->status}'.");
        }
        if ($proceeds < 0) {
            throw new AccountingException('Disposal proceeds cannot be negative.');
        }

        return DB::transaction(function () use ($asset, $disposalDate, $proceeds, $proceedsAccountId, $gainLossAccountId, $notes) {
            $accumulated = $this->getAccumulatedDepreciation($asset);
            $cost = round((float) $asset->purchase_cost, 2);
            $nbv = round($cost - $accumulated, 2);
            $proceeds = round($proceeds, 2);
            $gainLoss = round($proceeds - $nbv, 2);
            $dateStr = Carbon::parse($disposalDate)->toDateString();

            $lines = [];
            if ($proceeds > 0) {
                $lines[] = ['account_id' => $proceedsAccountId, 'type' => 'debit', 'amount' => $proceeds, 'description' => "Disposal proceeds for {$asset->code}"];
            }
            if ($accumulated > 0) {
                $lines[] = ['account_id' => $asset->accumulated_depreciation_account_id, 'type' => 'debit', 'amount' => $accumulated, 'description' => "Clear accumulated depreciation for {$asset->code}"];
            }
            $lines[] = ['account_id' => $asset->asset_account_id, 'type' => 'credit', 'amount' => $cost, 'description' => "Derecognize asset cost for {$asset->code}"];

            if ($gainLoss > 0.005) {
                $lines[] = ['account_id' => $gainLossAccountId, 'type' => 'credit', 'amount' => $gainLoss, 'description' => "Gain on disposal of {$asset->code}"];
            } elseif ($gainLoss < -0.005) {
                $lines[] = ['account_id' => $gainLossAccountId, 'type' => 'debit', 'amount' => abs($gainLoss), 'description' => "Loss on disposal of {$asset->code}"];
            }

            $entry = app(LedgerEngine::class)->createJournalEntry([
                'date'        => $dateStr,
                'reference'   => 'DISP-' . $asset->code,
                'type'        => JvType::ADJUSTMENT->value,
                'description' => $notes ?: "Disposal of Fixed Asset {$asset->name} ({$asset->code})",
                'lines'       => $lines,
            ]);
            $entry->post();

            $asset->update([
                'status'            => 'disposed',
                'disposed_at'       => $dateStr,
                'disposal_proceeds' => $proceeds,
            ]);

            return [
                'asset'          => $asset->fresh(),
                'journal_entry'  => $entry->fresh(['lines']),
                'net_book_value' => $nbv,
                'proceeds'       => $proceeds,
                'gain_loss'      => $gainLoss,
            ];
        });
    }

    /**
     * Full scrap write-off (`$writeOffAmount = null`) or partial impairment write-off (`$writeOffAmount > 0`).
     *
     * @return array{asset: FixedAsset, journal_entry: JournalEntry, write_off_amount: float, is_full_scrap: bool}
     */
    public function writeOffAsset(
        int $assetId,
        string $date,
        int $lossAccountId,
        ?float $writeOffAmount = null,
        ?string $reason = null
    ): array {
        $asset = FixedAsset::findOrFail($assetId);
        if ($asset->status !== 'active') {
            throw new AccountingException("Cannot write off asset '{$asset->code}' with status '{$asset->status}'.");
        }

        return DB::transaction(function () use ($asset, $date, $lossAccountId, $writeOffAmount, $reason) {
            $accumulated = $this->getAccumulatedDepreciation($asset);
            $cost = round((float) $asset->purchase_cost, 2);
            $nbv = round($cost - $accumulated, 2);
            $dateStr = Carbon::parse($date)->toDateString();

            if ($writeOffAmount === null) {
                // Full scrap write-off
                $lines = [];
                if ($accumulated > 0) {
                    $lines[] = ['account_id' => $asset->accumulated_depreciation_account_id, 'type' => 'debit', 'amount' => $accumulated, 'description' => "Clear accumulated depreciation on scrap of {$asset->code}"];
                }
                if ($nbv > 0) {
                    $lines[] = ['account_id' => $lossAccountId, 'type' => 'debit', 'amount' => $nbv, 'description' => "Scrap write-off loss for {$asset->code}"];
                }
                $lines[] = ['account_id' => $asset->asset_account_id, 'type' => 'credit', 'amount' => $cost, 'description' => "Derecognize scrapped asset {$asset->code}"];

                $entry = app(LedgerEngine::class)->createJournalEntry([
                    'date'        => $dateStr,
                    'reference'   => 'SCRAP-' . $asset->code,
                    'type'        => JvType::ADJUSTMENT->value,
                    'description' => $reason ?: "Full scrap write-off of {$asset->name} ({$asset->code})",
                    'lines'       => $lines,
                ]);
                $entry->post();

                $asset->update([
                    'status'      => 'written_off',
                    'disposed_at' => $dateStr,
                ]);

                return [
                    'asset'            => $asset->fresh(),
                    'journal_entry'    => $entry->fresh(['lines']),
                    'write_off_amount' => $nbv,
                    'is_full_scrap'    => true,
                ];
            }

            $partial = round($writeOffAmount, 2);
            if ($partial <= 0 || $partial > $nbv) {
                throw new AccountingException("Partial write-off amount ({$partial}) must be > 0 and <= current NBV ({$nbv}).");
            }

            $entry = app(LedgerEngine::class)->createJournalEntry([
                'date'        => $dateStr,
                'reference'   => 'IMPAIR-' . $asset->code,
                'type'        => JvType::ADJUSTMENT->value,
                'description' => $reason ?: "Partial impairment write-off of {$asset->name} ({$asset->code})",
                'lines'       => [
                    ['account_id' => $lossAccountId, 'type' => 'debit', 'amount' => $partial, 'description' => "Impairment loss - {$asset->code}"],
                    ['account_id' => $asset->asset_account_id, 'type' => 'credit', 'amount' => $partial, 'description' => "Reduce asset carrying cost - {$asset->code}"],
                ],
            ]);
            $entry->post();

            $asset->update([
                'purchase_cost' => round($cost - $partial, 2),
            ]);

            return [
                'asset'            => $asset->fresh(),
                'journal_entry'    => $entry->fresh(['lines']),
                'write_off_amount' => $partial,
                'is_full_scrap'    => false,
            ];
        });
    }

    /**
     * Revalue a Fixed Asset to a new Fair Value (IAS 16) adjusting asset cost and Revaluation Surplus / Loss.
     *
     * @return array{asset: FixedAsset, journal_entry: JournalEntry|null, previous_nbv: float, new_fair_value: float, revaluation_delta: float}
     */
    public function revalueAsset(
        int $assetId,
        string $date,
        float $fairValue,
        int $revaluationSurplusAccountId,
        ?int $revaluationLossAccountId = null
    ): array {
        $asset = FixedAsset::findOrFail($assetId);
        if ($asset->status !== 'active') {
            throw new AccountingException("Cannot revalue asset '{$asset->code}' with status '{$asset->status}'.");
        }
        if ($fairValue < 0) {
            throw new AccountingException('Revalued fair value cannot be negative.');
        }

        return DB::transaction(function () use ($asset, $date, $fairValue, $revaluationSurplusAccountId, $revaluationLossAccountId) {
            $accumulated = $this->getAccumulatedDepreciation($asset);
            $cost = round((float) $asset->purchase_cost, 2);
            $previousNbv = round($cost - $accumulated, 2);
            $fairValue = round($fairValue, 2);
            $delta = round($fairValue - $previousNbv, 2);
            $dateStr = Carbon::parse($date)->toDateString();

            if (abs($delta) < 0.005) {
                return [
                    'asset'             => $asset,
                    'journal_entry'     => null,
                    'previous_nbv'      => $previousNbv,
                    'new_fair_value'    => $fairValue,
                    'revaluation_delta' => 0.0,
                ];
            }

            $lines = [];
            $currentSurplus = round((float) ($asset->revaluation_surplus ?? 0), 2);
            $newSurplus = $currentSurplus;

            if ($delta > 0) {
                // Upward revaluation: Dr Asset, Cr Revaluation Surplus (Equity)
                $lines[] = ['account_id' => $asset->asset_account_id, 'type' => 'debit', 'amount' => $delta, 'description' => "Upward revaluation of {$asset->code}"];
                $lines[] = ['account_id' => $revaluationSurplusAccountId, 'type' => 'credit', 'amount' => $delta, 'description' => "Revaluation surplus reserve - {$asset->code}"];
                $newSurplus = round($currentSurplus + $delta, 2);
            } else {
                // Downward revaluation: first reverse existing surplus, remainder to P&L Revaluation Loss
                $decrease = abs($delta);
                $absorbFromSurplus = min($currentSurplus, $decrease);
                $lossPortion = round($decrease - $absorbFromSurplus, 2);

                if ($lossPortion > 0 && !$revaluationLossAccountId) {
                    throw new AccountingException('Downward revaluation exceeds existing Revaluation Surplus; revaluationLossAccountId is required.');
                }

                if ($absorbFromSurplus > 0) {
                    $lines[] = ['account_id' => $revaluationSurplusAccountId, 'type' => 'debit', 'amount' => $absorbFromSurplus, 'description' => "Reverse revaluation surplus - {$asset->code}"];
                }
                if ($lossPortion > 0) {
                    $lines[] = ['account_id' => $revaluationLossAccountId, 'type' => 'debit', 'amount' => $lossPortion, 'description' => "Revaluation impairment loss - {$asset->code}"];
                }
                $lines[] = ['account_id' => $asset->asset_account_id, 'type' => 'credit', 'amount' => $decrease, 'description' => "Downward revaluation of {$asset->code}"];
                $newSurplus = round($currentSurplus - $absorbFromSurplus, 2);
            }

            $entry = app(LedgerEngine::class)->createJournalEntry([
                'date'        => $dateStr,
                'reference'   => 'REVAL-' . $asset->code,
                'type'        => JvType::ADJUSTMENT->value,
                'description' => "Asset revaluation (IAS 16) for {$asset->name} ({$asset->code})",
                'lines'       => $lines,
            ]);
            $entry->post();

            $asset->update([
                'purchase_cost'       => round($cost + $delta, 2),
                'revaluation_surplus' => $newSurplus,
            ]);

            return [
                'asset'             => $asset->fresh(),
                'journal_entry'     => $entry->fresh(['lines']),
                'previous_nbv'      => $previousNbv,
                'new_fair_value'    => $fairValue,
                'revaluation_delta' => $delta,
            ];
        });
    }

    protected function getAccumulatedDepreciation(FixedAsset $asset): float
    {
        return round((float) DepreciationLog::where('fixed_asset_id', $asset->id)
            ->whereHas('journalEntry', function ($q) {
                $q->where('status', JvStatus::POSTED);
            })
            ->sum('amount'), 2);
    }
}
