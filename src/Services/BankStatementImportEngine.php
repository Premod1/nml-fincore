<?php

namespace Nml\FinCore\Services;

use Carbon\Carbon;
use Nml\FinCore\Exceptions\AccountingException;
use Nml\FinCore\Models\Account;
use Nml\FinCore\Models\BankStatementLine;

class BankStatementImportEngine
{
    /**
     * Parse electronic bank statements (OFX, QIF, SWIFT MT940, ISO 20022 CAMT.053) into normalized transactions.
     *
     * Ledger-side mapping:
     * - Positive / Credit on bank statement (deposit)    => type = 'debit'  (increases Bank Asset)
     * - Negative / Debit on bank statement (withdrawal)  => type = 'credit' (decreases Bank Asset)
     *
     * @return array<int, array{date: string, amount: float, type: string, reference: ?string, description: ?string, external_id: ?string}>
     */
    public function parseStatement(string $content, string $format): array
    {
        $fmt = strtolower(trim($format));

        return match ($fmt) {
            'ofx'     => $this->parseOfx($content),
            'qif'     => $this->parseQif($content),
            'mt940'   => $this->parseMt940($content),
            'camt053', 'camt.053' => $this->parseCamt053($content),
            default   => throw new AccountingException("Unsupported bank statement format '{$format}'. Supported: ofx, qif, mt940, camt053."),
        };
    }

    /**
     * Import and stage parsed bank statement lines with SHA-256 duplicate detection.
     *
     * @return array{imported_count: int, duplicate_count: int, lines: array<int, BankStatementLine>, duplicates: array<int, array<string, mixed>>}
     */
    public function importBankStatement(
        int $accountId,
        string $content,
        string $format,
        ?int $reconciliationId = null
    ): array {
        if (!Account::find($accountId)) {
            throw new AccountingException("Bank account #{$accountId} not found.");
        }

        $normalizedFormat = strtolower(trim($format)) === 'camt.053' ? 'camt053' : strtolower(trim($format));
        $parsed = $this->parseStatement($content, $normalizedFormat);

        $imported = [];
        $duplicates = [];

        foreach ($parsed as $tx) {
            $hash = $this->computeHash($accountId, $tx);

            $exists = BankStatementLine::where('account_id', $accountId)
                ->where('transaction_hash', $hash)
                ->exists();

            if ($exists) {
                $duplicates[] = $tx;
                continue;
            }

            $line = BankStatementLine::create([
                'account_id'             => $accountId,
                'bank_reconciliation_id' => $reconciliationId,
                'format'                 => $normalizedFormat,
                'external_id'            => $tx['external_id'] ?? null,
                'transaction_hash'       => $hash,
                'transaction_date'       => $tx['date'],
                'amount'                 => round((float) $tx['amount'], 2),
                'type'                   => $tx['type'],
                'reference'              => $tx['reference'] ?? null,
                'description'            => $tx['description'] ?? null,
                'status'                 => 'unmatched',
                'raw_payload'            => $tx,
            ]);

            $imported[] = $line;
        }

        return [
            'imported_count'  => count($imported),
            'duplicate_count' => count($duplicates),
            'lines'           => $imported,
            'duplicates'      => $duplicates,
        ];
    }

    protected function parseOfx(string $content): array
    {
        $transactions = [];
        if (preg_match_all('/<STMTTRN>(.*?)<\/STMTTRN>/is', $content, $blocks)) {
            foreach ($blocks[1] as $block) {
                $dtPosted = $this->extractOfxTag($block, 'DTPOSTED');
                $trnAmt = $this->extractOfxTag($block, 'TRNAMT');
                $fitId = $this->extractOfxTag($block, 'FITID');
                $name = $this->extractOfxTag($block, 'NAME');
                $memo = $this->extractOfxTag($block, 'MEMO');
                $checkNum = $this->extractOfxTag($block, 'CHECKNUM');

                if ($dtPosted === null || $trnAmt === null) {
                    continue;
                }

                $rawAmt = (float) $trnAmt;
                $dateStr = Carbon::createFromFormat('Ymd', substr(preg_replace('/\D/', '', $dtPosted), 0, 8))->toDateString();

                $transactions[] = [
                    'date'        => $dateStr,
                    'amount'      => round(abs($rawAmt), 2),
                    'type'        => $rawAmt >= 0 ? 'debit' : 'credit',
                    'reference'   => $checkNum ?: $fitId,
                    'description' => trim(implode(' - ', array_filter([$name, $memo]))) ?: null,
                    'external_id' => $fitId,
                ];
            }
        }

        return $transactions;
    }

    protected function extractOfxTag(string $block, string $tag): ?string
    {
        if (preg_match('/<' . preg_quote($tag, '/') . '>([^<\r\n]+)/i', $block, $m)) {
            return trim($m[1]);
        }

        return null;
    }

    protected function parseQif(string $content): array
    {
        $transactions = [];
        $records = preg_split('/^\^/m', $content);

        foreach ($records as $record) {
            $lines = preg_split('/\r?\n/', trim($record));
            $date = null;
            $amount = null;
            $payee = null;
            $memo = null;
            $number = null;

            foreach ($lines as $line) {
                $line = trim($line);
                if ($line === '' || str_starts_with($line, '!')) {
                    continue;
                }
                $code = $line[0];
                $val = trim(substr($line, 1));

                match ($code) {
                    'D' => $date = $this->parseFlexibleDate($val),
                    'T', 'U' => $amount = (float) str_replace(',', '', $val),
                    'P' => $payee = $val,
                    'M' => $memo = $val,
                    'N' => $number = $val,
                    default => null,
                };
            }

            if ($date !== null && $amount !== null) {
                $transactions[] = [
                    'date'        => $date,
                    'amount'      => round(abs($amount), 2),
                    'type'        => $amount >= 0 ? 'debit' : 'credit',
                    'reference'   => $number,
                    'description' => trim(implode(' - ', array_filter([$payee, $memo]))) ?: null,
                    'external_id' => $number,
                ];
            }
        }

        return $transactions;
    }

    protected function parseMt940(string $content): array
    {
        $transactions = [];
        $lines = preg_split('/\r?\n/', $content);
        $current = null;

        foreach ($lines as $line) {
            $line = trim($line);
            if (preg_match('/^:61:(\d{6})(?:\d{4})?(C|D|RC|RD)([0-9,]+)([A-Z0-9]{4})([^\/\r\n]*)(?:\/\/(.*))?$/', $line, $m)) {
                if ($current !== null) {
                    $transactions[] = $current;
                }

                $yymmdd = $m[1];
                $dc = $m[2];
                $amt = (float) str_replace(',', '.', $m[3]);
                $ref = trim($m[5] ?: ($m[6] ?? ''));
                $dateStr = Carbon::createFromFormat('ymd', $yymmdd)->toDateString();

                // Bank Credit (C / RD) = Deposit into account => Ledger Debit
                // Bank Debit  (D / RC) = Withdrawal from account => Ledger Credit
                $ledgerType = in_array($dc, ['C', 'RD'], true) ? 'debit' : 'credit';

                $current = [
                    'date'        => $dateStr,
                    'amount'      => round(abs($amt), 2),
                    'type'        => $ledgerType,
                    'reference'   => $ref !== '' ? $ref : null,
                    'description' => null,
                    'external_id' => $ref !== '' ? $ref : null,
                ];
            } elseif ($current !== null && str_starts_with($line, ':86:')) {
                $narration = trim(substr($line, 4));
                $current['description'] = $current['description']
                    ? $current['description'] . ' ' . $narration
                    : $narration;
            }
        }

        if ($current !== null) {
            $transactions[] = $current;
        }

        return $transactions;
    }

    protected function parseCamt053(string $content): array
    {
        $transactions = [];
        libxml_use_internal_errors(true);
        $xml = simplexml_load_string($content);
        if (!$xml) {
            throw new AccountingException('Invalid CAMT.053 XML payload.');
        }

        // Strip namespaces for clean XPath across camt.053.001.02 / .04 / .08 versions
        $cleanXml = preg_replace('/xmlns[^=]*="[^"]*"/i', '', $content);
        $doc = simplexml_load_string($cleanXml);
        if (!$doc) {
            throw new AccountingException('Unable to parse CAMT.053 XML document.');
        }

        $entries = $doc->xpath('//Ntry') ?: [];
        foreach ($entries as $ntry) {
            $amt = (float) ($ntry->Amt ?? 0);
            $cdtDbt = strtoupper((string) ($ntry->CdtDbtInd ?? 'CRDT'));
            $bookDate = (string) ($ntry->BookgDt->Dt ?? $ntry->ValDt->Dt ?? '');
            $acctSvcrRef = trim((string) ($ntry->AcctSvcrRef ?? ''));
            $addtlInfo = trim((string) ($ntry->AddtlNtryInf ?? ''));

            if ($bookDate === '' || $amt <= 0) {
                continue;
            }

            $transactions[] = [
                'date'        => Carbon::parse($bookDate)->toDateString(),
                'amount'      => round(abs($amt), 2),
                'type'        => $cdtDbt === 'CRDT' ? 'debit' : 'credit',
                'reference'   => $acctSvcrRef !== '' ? $acctSvcrRef : null,
                'description' => $addtlInfo !== '' ? $addtlInfo : null,
                'external_id' => $acctSvcrRef !== '' ? $acctSvcrRef : null,
            ];
        }

        return $transactions;
    }

    protected function parseFlexibleDate(string $raw): string
    {
        $clean = str_replace("'", '/', trim($raw));
        if (preg_match('/^(\d{1,2})\/(\d{1,2})\/(\d{2,4})$/', $clean, $m)) {
            $year = strlen($m[3]) === 2 ? '20' . $m[3] : $m[3];
            return Carbon::create((int) $year, (int) $m[1], (int) $m[2])->toDateString();
        }

        return Carbon::parse($clean)->toDateString();
    }

    protected function computeHash(int $accountId, array $tx): string
    {
        return hash('sha256', implode('|', [
            $accountId,
            $tx['date'],
            number_format((float) $tx['amount'], 2, '.', ''),
            $tx['type'],
            (string) ($tx['external_id'] ?? $tx['reference'] ?? ''),
            (string) ($tx['description'] ?? ''),
        ]));
    }
}
