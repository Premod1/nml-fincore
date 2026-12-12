<?php

namespace Nml\FinCore\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Nml\FinCore\Enums\JvType;
use Nml\FinCore\Exceptions\AccountingException;
use Nml\FinCore\Models\JournalEntry;

class RealizedForexEngine
{
    /**
     * Settle a foreign-currency Receivable (AR) or Payable (AP) payment and automatically post
     * realized foreign exchange gain or loss lines.
     *
     * @return array{
     *   journal_entry: JournalEntry,
     *   currency: string,
     *   fc_amount: float,
     *   billing_rate: float,
     *   settlement_rate: float,
     *   billed_functional: float,
     *   settled_functional: float,
     *   realized_gain_loss: float,
     *   is_gain: bool
     * }
     */
    public function settleForeignCurrencyPayment(array $data): array
    {
        $settlementType = strtolower((string) ($data['settlement_type'] ?? ''));
        if (!in_array($settlementType, ['receivable', 'payable'], true)) {
            throw new AccountingException("Invalid settlement_type '{$settlementType}'. Expected 'receivable' or 'payable'.");
        }

        $fcAmount = round((float) ($data['fc_amount'] ?? 0), 4);
        $billingRate = (float) ($data['billing_rate'] ?? 0);
        $settlementRate = (float) ($data['settlement_rate'] ?? 0);

        if ($fcAmount <= 0 || $billingRate <= 0 || $settlementRate <= 0) {
            throw new AccountingException('fc_amount, billing_rate, and settlement_rate must all be greater than zero.');
        }

        $currency = strtoupper((string) ($data['currency'] ?? 'USD'));
        $billedFunctional = round($fcAmount * $billingRate, 2);
        $settledFunctional = round($fcAmount * $settlementRate, 2);

        // Positive = Gain, Negative = Loss
        $realizedGainLoss = $settlementType === 'receivable'
            ? round($settledFunctional - $billedFunctional, 2)
            : round($billedFunctional - $settledFunctional, 2);

        $tolerance = (float) config('accounting.rounding_tolerance', 0.005);
        $date = Carbon::parse($data['date'] ?? now())->toDateString();

        return DB::transaction(function () use (
            $data,
            $settlementType,
            $currency,
            $fcAmount,
            $billingRate,
            $settlementRate,
            $billedFunctional,
            $settledFunctional,
            $realizedGainLoss,
            $tolerance,
            $date
        ) {
            $lines = [];
            $partnerType = $data['partnerable_type'] ?? null;
            $partnerId = $data['partnerable_id'] ?? null;

            if ($settlementType === 'receivable') {
                // Dr Bank = settledFunctional, Cr AR = billedFunctional
                $lines[] = [
                    'account_id'  => $data['bank_account_id'],
                    'type'        => 'debit',
                    'amount'      => $settledFunctional,
                    'description' => "FX receipt {$fcAmount} {$currency} @ {$settlementRate}",
                ];
                $lines[] = [
                    'account_id'       => $data['control_account_id'],
                    'type'             => 'credit',
                    'amount'           => $billedFunctional,
                    'description'      => "Clear AR {$fcAmount} {$currency} @ billing rate {$billingRate}",
                    'partnerable_type' => $partnerType,
                    'partnerable_id'   => $partnerId,
                ];
            } else {
                // Dr AP = billedFunctional, Cr Bank = settledFunctional
                $lines[] = [
                    'account_id'       => $data['control_account_id'],
                    'type'             => 'debit',
                    'amount'           => $billedFunctional,
                    'description'      => "Clear AP {$fcAmount} {$currency} @ billing rate {$billingRate}",
                    'partnerable_type' => $partnerType,
                    'partnerable_id'   => $partnerId,
                ];
                $lines[] = [
                    'account_id'  => $data['bank_account_id'],
                    'type'        => 'credit',
                    'amount'      => $settledFunctional,
                    'description' => "FX payment {$fcAmount} {$currency} @ {$settlementRate}",
                ];
            }

            if ($realizedGainLoss > $tolerance) {
                if (empty($data['gain_account_id'])) {
                    throw new AccountingException('gain_account_id is required when a realized forex gain occurs.');
                }
                $lines[] = [
                    'account_id'  => $data['gain_account_id'],
                    'type'        => 'credit',
                    'amount'      => $realizedGainLoss,
                    'description' => "Realized FX Gain ({$currency} {$billingRate} -> {$settlementRate})",
                ];
            } elseif ($realizedGainLoss < -$tolerance) {
                if (empty($data['loss_account_id'])) {
                    throw new AccountingException('loss_account_id is required when a realized forex loss occurs.');
                }
                $lines[] = [
                    'account_id'  => $data['loss_account_id'],
                    'type'        => 'debit',
                    'amount'      => abs($realizedGainLoss),
                    'description' => "Realized FX Loss ({$currency} {$billingRate} -> {$settlementRate})",
                ];
            }

            $entry = app(LedgerEngine::class)->createJournalEntry([
                'date'        => $date,
                'reference'   => $data['reference'] ?? "FX-SET-{$currency}",
                'type'        => JvType::GENERAL->value,
                'description' => $data['description'] ?? "FX {$settlementType} settlement ({$fcAmount} {$currency})",
                'sbu_code'    => $data['sbu_code'] ?? null,
                'created_by'  => $data['created_by'] ?? null,
                'lines'       => $lines,
            ]);
            $entry->post();

            return [
                'journal_entry'      => $entry->fresh(['lines']),
                'currency'           => $currency,
                'fc_amount'          => $fcAmount,
                'billing_rate'       => $billingRate,
                'settlement_rate'    => $settlementRate,
                'billed_functional'  => $billedFunctional,
                'settled_functional' => $settledFunctional,
                'realized_gain_loss' => $realizedGainLoss,
                'is_gain'            => $realizedGainLoss >= 0,
            ];
        });
    }
}
