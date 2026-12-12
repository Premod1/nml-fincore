<?php

namespace Nml\FinCore\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Nml\FinCore\Enums\JvType;
use Nml\FinCore\Exceptions\AccountingException;
use Nml\FinCore\Models\PaymentRun;

class PaymentRunEngine
{
    /**
     * Create a batch payment run and generate SEPA ISO 20022 (pain.001.001.03), NACHA ACH, or CSV file.
     */
    public function createPaymentRun(array $data): PaymentRun
    {
        $items = $data['items'] ?? [];
        if (empty($items)) {
            throw new AccountingException('Payment run requires at least one vendor payable item.');
        }

        $format = strtolower((string) ($data['format'] ?? 'sepa_xml'));
        if (!in_array($format, ['sepa_xml', 'nacha_ach', 'csv'], true)) {
            throw new AccountingException("Unsupported payment file format '{$format}'. Expected sepa_xml, nacha_ach, or csv.");
        }

        $paymentDate = Carbon::parse($data['payment_date'] ?? now())->toDateString();
        $runNumber = $data['run_number'] ?? ('PRUN-' . date('Ymd', strtotime($paymentDate)) . '-' . str_pad((string) (PaymentRun::count() + 1), 4, '0', STR_PAD_LEFT));
        $currency = strtoupper((string) ($data['currency'] ?? config('accounting.currency', 'LKR')));

        return DB::transaction(function () use ($data, $items, $format, $paymentDate, $runNumber, $currency) {
            $total = 0.0;
            foreach ($items as $item) {
                $amt = round((float) ($item['amount'] ?? 0), 2);
                if ($amt <= 0) {
                    throw new AccountingException('Every payment run item must have an amount greater than zero.');
                }
                $total = round($total + $amt, 2);
            }

            $run = PaymentRun::create([
                'run_number'      => $runNumber,
                'payment_date'    => $paymentDate,
                'cutoff_date'     => !empty($data['cutoff_date']) ? Carbon::parse($data['cutoff_date'])->toDateString() : $paymentDate,
                'bank_account_id' => (int) $data['bank_account_id'],
                'ap_account_id'   => (int) $data['ap_account_id'],
                'format'          => $format,
                'total_amount'    => $total,
                'item_count'      => count($items),
                'status'          => 'draft',
                'currency'        => $currency,
                'sbu_code'        => $data['sbu_code'] ?? null,
            ]);

            foreach ($items as $item) {
                $run->items()->create([
                    'vendor_name'      => $item['vendor_name'],
                    'vendor_account'   => $item['vendor_account'],
                    'routing_or_bic'   => $item['routing_or_bic'] ?? null,
                    'partnerable_type' => $item['partnerable_type'] ?? null,
                    'partnerable_id'   => $item['partnerable_id'] ?? null,
                    'amount'           => round((float) $item['amount'], 2),
                    'reference'        => $item['reference'] ?? $runNumber,
                ]);
            }

            $run->load('items');
            $fileContent = $this->generateDisbursementFile($run, $data);
            $run->update(['file_content' => $fileContent]);

            return $run->fresh(['items']);
        });
    }

    /**
     * Dispatch a draft payment run and automatically post the bulk AP settlement journal entry.
     */
    public function dispatchPaymentRun(int $paymentRunId, ?int $userId = null): PaymentRun
    {
        return DB::transaction(function () use ($paymentRunId, $userId) {
            $run = PaymentRun::with('items')->lockForUpdate()->findOrFail($paymentRunId);
            if ($run->status !== 'draft') {
                throw new AccountingException("Payment run {$run->run_number} is already '{$run->status}' and cannot be dispatched again.");
            }

            $lines = [];
            foreach ($run->items as $item) {
                $lines[] = [
                    'account_id'       => $run->ap_account_id,
                    'type'             => 'debit',
                    'amount'           => $item->amount,
                    'description'      => "Batch payment to {$item->vendor_name} ({$item->reference})",
                    'partnerable_type' => $item->partnerable_type,
                    'partnerable_id'   => $item->partnerable_id,
                ];
            }

            $lines[] = [
                'account_id'    => $run->bank_account_id,
                'type'          => 'credit',
                'amount'        => $run->total_amount,
                'description'   => "Batch disbursement {$run->run_number} ({$run->item_count} payments)",
                'cash_flow_tag' => 'supplier_payments',
            ];

            $entry = app(LedgerEngine::class)->createJournalEntry([
                'date'        => $run->payment_date->toDateString(),
                'reference'   => $run->run_number,
                'type'        => JvType::GENERAL->value,
                'description' => "Batch Vendor Payment Run {$run->run_number} ({$run->format})",
                'sbu_code'    => $run->sbu_code,
                'created_by'  => $userId,
                'lines'       => $lines,
            ]);
            $entry->post();

            $run->update([
                'status'           => 'dispatched',
                'journal_entry_id' => $entry->id,
            ]);

            return $run->fresh(['items', 'journalEntry']);
        });
    }

    protected function generateDisbursementFile(PaymentRun $run, array $meta): string
    {
        $debtorName = htmlspecialchars((string) ($meta['debtor_name'] ?? 'Company Treasury'), ENT_XML1);
        $debtorIban = htmlspecialchars((string) ($meta['debtor_iban'] ?? 'DE89370400440532013000'), ENT_XML1);

        if ($run->format === 'sepa_xml') {
            $txXml = '';
            foreach ($run->items as $idx => $item) {
                $e2e = htmlspecialchars($run->run_number . '-' . ($idx + 1), ENT_XML1);
                $vName = htmlspecialchars($item->vendor_name, ENT_XML1);
                $vAcc = htmlspecialchars($item->vendor_account, ENT_XML1);
                $vRef = htmlspecialchars((string) $item->reference, ENT_XML1);
                $amt = number_format($item->amount, 2, '.', '');
                $txXml .= "      <CdtTrfTxInf><PmtId><EndToEndId>{$e2e}</EndToEndId></PmtId><Amt><InstdAmt Ccy=\"{$run->currency}\">{$amt}</InstdAmt></Amt><Cdtr><Nm>{$vName}</Nm></Cdtr><CdtrAcct><Id><IBAN>{$vAcc}</IBAN></Id></CdtrAcct><RmtInf><Ustrd>{$vRef}</Ustrd></RmtInf></CdtTrfTxInf>\n";
            }

            $ctrlSum = number_format($run->total_amount, 2, '.', '');
            $creDtTm = now()->format('Y-m-d\TH:i:s');
            $reqDate = $run->payment_date->toDateString();

            return "<?xml version=\"1.0\" encoding=\"UTF-8\"?>\n"
                . "<Document xmlns=\"urn:iso:std:iso:20022:tech:xsd:pain.001.001.03\">\n"
                . "  <CstmrCdtTrfInitn>\n"
                . "    <GrpHdr><MsgId>{$run->run_number}</MsgId><CreDtTm>{$creDtTm}</CreDtTm><NbOfTxs>{$run->item_count}</NbOfTxs><CtrlSum>{$ctrlSum}</CtrlSum><InitgPty><Nm>{$debtorName}</Nm></InitgPty></GrpHdr>\n"
                . "    <PmtInf><PmtInfId>{$run->run_number}</PmtInfId><PmtMtd>TRF</PmtMtd><NbOfTxs>{$run->item_count}</NbOfTxs><CtrlSum>{$ctrlSum}</CtrlSum><ReqdExctnDt>{$reqDate}</ReqdExctnDt><Dbtr><Nm>{$debtorName}</Nm></Dbtr><DbtrAcct><Id><IBAN>{$debtorIban}</IBAN></Id></DbtrAcct>\n"
                . $txXml
                . "    </PmtInf>\n"
                . "  </CstmrCdtTrfInitn>\n"
                . "</Document>";
        }

        if ($run->format === 'nacha_ach') {
            $lines = [];
            $lines[] = sprintf('101 %9s %9s%6s%4sA094101%-23s%-23s', '021000021', '123456789', $run->payment_date->format('ymd'), now()->format('Hi'), 'BANK', 'COMPANY');
            $lines[] = sprintf('5220%-16s%20s%10sCCD%-10s%6s', 'COMPANY', '', '1234567890', 'VENDORPAY', $run->payment_date->format('ymd'));
            $totalCents = 0;
            foreach ($run->items as $idx => $item) {
                $cents = (int) round($item->amount * 100);
                $totalCents += $cents;
                $routing = str_pad(substr((string) ($item->routing_or_bic ?? '021000021'), 0, 9), 9, '0');
                $acct = str_pad(substr($item->vendor_account, 0, 17), 17, ' ');
                $lines[] = sprintf('622%9s%17s%010d%-15s%-22s0%07d', $routing, $acct, $cents, substr((string) $item->reference, 0, 15), substr($item->vendor_name, 0, 22), $idx + 1);
            }
            $lines[] = sprintf('8220%06d%010d%012d%012d', $run->item_count, 0, 0, $totalCents);
            $lines[] = sprintf('9000001%06d%08d%010d%012d%012d', 1, $run->item_count, 0, 0, $totalCents);

            return implode("\n", $lines);
        }

        // Standard CSV
        $csv = ["run_number,payment_date,vendor_name,vendor_account,routing_or_bic,currency,amount,reference"];
        foreach ($run->items as $item) {
            $csv[] = implode(',', [
                $run->run_number,
                $run->payment_date->toDateString(),
                '"' . str_replace('"', '""', $item->vendor_name) . '"',
                $item->vendor_account,
                $item->routing_or_bic ?? '',
                $run->currency,
                number_format($item->amount, 2, '.', ''),
                '"' . str_replace('"', '""', (string) $item->reference) . '"',
            ]);
        }

        return implode("\n", $csv);
    }
}
