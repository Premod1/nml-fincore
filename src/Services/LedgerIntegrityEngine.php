<?php

namespace Nml\FinCore\Services;

use Nml\FinCore\Models\JournalEntry;

class LedgerIntegrityEngine
{
    public const GENESIS_HASH = '0000000000000000000000000000000000000000000000000000000000000000';

    /**
     * Prepare the next immutable hash-chain fields (`chain_sequence`, `previous_hash`, `entry_hash`)
     * for a JournalEntry being posted.
     *
     * @return array{chain_sequence: int, previous_hash: string, entry_hash: string}
     */
    public function buildSealPayload(JournalEntry $entry, string $postedAtIso): array
    {
        $lastSealed = JournalEntry::whereNotNull('chain_sequence')
            ->orderByDesc('chain_sequence')
            ->lockForUpdate()
            ->first();

        $sequence = $lastSealed ? ((int) $lastSealed->chain_sequence + 1) : 1;
        $previousHash = $lastSealed ? (string) $lastSealed->entry_hash : self::GENESIS_HASH;
        $entryHash = $this->computeHash($entry, $previousHash, $sequence, $postedAtIso);

        return [
            'chain_sequence' => $sequence,
            'previous_hash'  => $previousHash,
            'entry_hash'     => $entryHash,
        ];
    }

    /**
     * Compute deterministic SHA-256 hash incorporating sequence, previous hash, entry metadata, and lines.
     */
    public function computeHash(
        JournalEntry $entry,
        string $previousHash,
        int $sequence,
        string $postedAtIso
    ): string {
        $lines = $entry->lines()
            ->orderBy('id')
            ->get()
            ->map(fn ($l) => [
                'account_id' => (int) $l->account_id,
                'type'       => (string) $l->type,
                'amount'     => number_format((float) $l->amount, 4, '.', ''),
                'fc_amount'  => number_format((float) ($l->fc_amount ?? $l->amount), 4, '.', ''),
            ])
            ->values()
            ->all();

        $payload = json_encode([
            'seq'           => $sequence,
            'prev'          => $previousHash,
            'entry_number'  => (string) $entry->entry_number,
            'date'          => $entry->date instanceof \Carbon\CarbonInterface ? $entry->date->toDateString() : (string) $entry->date,
            'currency'      => (string) $entry->currency,
            'exchange_rate' => number_format((float) $entry->exchange_rate, 6, '.', ''),
            'sbu_code'      => (string) ($entry->sbu_code ?? ''),
            'posted_at'     => $postedAtIso,
            'lines'         => $lines,
        ], JSON_UNESCAPED_SLASHES);

        return hash('sha256', (string) $payload);
    }

    /**
     * Verify the entire cryptographic hash chain across all sealed journal entries.
     * Detects silent row modifications, line amount tampering, and row deletions.
     *
     * @return array{is_valid: bool, checked_count: int, violations: array<int, array<string, mixed>>}
     */
    public function verifyLedgerIntegrity(): array
    {
        $entries = JournalEntry::with('lines')
            ->whereNotNull('chain_sequence')
            ->orderBy('chain_sequence')
            ->get();

        $expectedSequence = 1;
        $expectedPrevHash = self::GENESIS_HASH;
        $violations = [];

        foreach ($entries as $entry) {
            if ((int) $entry->chain_sequence !== $expectedSequence) {
                $violations[] = [
                    'entry_id'        => $entry->id,
                    'entry_number'    => $entry->entry_number,
                    'reason'          => "Sequence gap detected (expected #{$expectedSequence}, found #{$entry->chain_sequence}) — possible row deletion.",
                ];
            }

            if ((string) $entry->previous_hash !== $expectedPrevHash) {
                $violations[] = [
                    'entry_id'     => $entry->id,
                    'entry_number' => $entry->entry_number,
                    'reason'       => 'Broken chain link: previous_hash does not match prior entry_hash.',
                ];
            }

            $postedAtIso = $entry->approved_at ? $entry->approved_at->format('Y-m-d H:i:s') : '';
            $recomputed = $this->computeHash($entry, (string) $entry->previous_hash, (int) $entry->chain_sequence, $postedAtIso);

            if (!hash_equals((string) $entry->entry_hash, $recomputed)) {
                $violations[] = [
                    'entry_id'     => $entry->id,
                    'entry_number' => $entry->entry_number,
                    'reason'       => 'Hash mismatch: journal entry or its lines were silently tampered with.',
                ];
            }

            $expectedSequence = (int) $entry->chain_sequence + 1;
            $expectedPrevHash = (string) $entry->entry_hash;
        }

        return [
            'is_valid'      => empty($violations),
            'checked_count' => $entries->count(),
            'violations'    => $violations,
        ];
    }
}
