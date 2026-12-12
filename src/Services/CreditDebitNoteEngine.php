<?php

namespace Nml\FinCore\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Nml\FinCore\Enums\JvType;
use Nml\FinCore\Exceptions\AccountingException;
use Nml\FinCore\Models\CreditDebitNote;
use Nml\FinCore\Models\CreditDebitNoteAllocation;
use Nml\FinCore\Models\JournalEntryLine;

class CreditDebitNoteEngine
{
    /**
     * Issue a Customer Credit Note (sales return / price adjustment):
     *   Dr Sales Returns / Revenue Account
     *   Cr Accounts Receivable (with partnerable metadata)
     */
    public function issueCreditNote(array $data): CreditDebitNote
    {
        return $this->issueNote('credit_note', $data);
    }

    /**
     * Issue a Vendor Debit Note (purchase return / vendor allowance):
     *   Dr Accounts Payable (with partnerable metadata)
     *   Cr Purchase Returns / Expense Account
     */
    public function issueDebitNote(array $data): CreditDebitNote
    {
        return $this->issueNote('debit_note', $data);
    }

    /**
     * Allocate a Credit/Debit Note against a specific original posted invoice/bill JournalEntryLine.
     */
    public function allocateToLine(
        int $noteId,
        int $targetJournalEntryLineId,
        float $amount,
        ?string $notes = null
    ): CreditDebitNoteAllocation {
        $amount = round($amount, 2);
        if ($amount <= 0) {
            throw new AccountingException('Allocation amount must be greater than zero.');
        }

        return DB::transaction(function () use ($noteId, $targetJournalEntryLineId, $amount, $notes) {
            $note = CreditDebitNote::lockForUpdate()->findOrFail($noteId);
            if ($note->status === 'void' || $note->status === 'fully_allocated') {
                throw new AccountingException("Note {$note->note_number} cannot be allocated in status '{$note->status}'.");
            }

            $tolerance = (float) config('accounting.rounding_tolerance', 0.005);
            if ($amount > $note->remaining_amount + $tolerance) {
                throw new AccountingException("Allocation amount ({$amount}) exceeds remaining note balance ({$note->remaining_amount}).");
            }

            $targetLine = JournalEntryLine::findOrFail($targetJournalEntryLineId);
            $alreadyAllocatedToLine = (float) CreditDebitNoteAllocation::where('target_journal_entry_line_id', $targetLine->id)->sum('allocated_amount');
            $lineRemaining = round((float) $targetLine->amount - $alreadyAllocatedToLine, 2);

            if ($amount > $lineRemaining + $tolerance) {
                throw new AccountingException("Allocation amount ({$amount}) exceeds remaining allocatable amount ({$lineRemaining}) on target line #{$targetLine->id}.");
            }

            $allocation = CreditDebitNoteAllocation::create([
                'note_id'                      => $note->id,
                'target_journal_entry_line_id' => $targetLine->id,
                'allocated_amount'             => $amount,
                'allocated_at'                 => now(),
                'notes'                        => $notes,
            ]);

            $newAllocated = round($note->allocated_amount + $amount, 2);
            $newRemaining = max(0.0, round($note->total_amount - $newAllocated, 2));
            $newStatus = $newRemaining <= $tolerance ? 'fully_allocated' : 'partially_allocated';

            $note->update([
                'allocated_amount' => $newAllocated,
                'remaining_amount' => $newRemaining,
                'status'           => $newStatus,
            ]);

            return $allocation->load(['note', 'targetLine']);
        });
    }

    protected function issueNote(string $type, array $data): CreditDebitNote
    {
        $amount = round((float) ($data['amount'] ?? 0), 2);
        if ($amount <= 0) {
            throw new AccountingException('Credit/Debit note amount must be greater than zero.');
        }

        if (empty($data['partnerable_type']) || empty($data['partnerable_id'])) {
            throw new AccountingException('partnerable_type and partnerable_id are required.');
        }

        $date = Carbon::parse($data['date'] ?? now())->toDateString();
        $prefix = $type === 'credit_note' ? 'CN' : 'DN';
        $noteNumber = $data['note_number'] ?? ($prefix . '-' . date('Y', strtotime($date)) . '-' . str_pad((string) (CreditDebitNote::count() + 1), 5, '0', STR_PAD_LEFT));
        $controlId = (int) $data['control_account_id'];
        $counterId = (int) $data['counter_account_id'];

        return DB::transaction(function () use ($type, $data, $amount, $date, $noteNumber, $controlId, $counterId) {
            if ($type === 'credit_note') {
                // Customer Credit Note: Dr Sales Returns/Revenue, Cr AR
                $lines = [
                    ['account_id' => $counterId, 'type' => 'debit', 'amount' => $amount, 'description' => $data['reason'] ?? "Credit Note {$noteNumber}"],
                    [
                        'account_id'       => $controlId,
                        'type'             => 'credit',
                        'amount'           => $amount,
                        'description'      => "AR adjustment - {$noteNumber}",
                        'partnerable_type' => $data['partnerable_type'],
                        'partnerable_id'   => $data['partnerable_id'],
                    ],
                ];
            } else {
                // Vendor Debit Note: Dr AP, Cr Purchase Returns/Expense
                $lines = [
                    [
                        'account_id'       => $controlId,
                        'type'             => 'debit',
                        'amount'           => $amount,
                        'description'      => "AP adjustment - {$noteNumber}",
                        'partnerable_type' => $data['partnerable_type'],
                        'partnerable_id'   => $data['partnerable_id'],
                    ],
                    ['account_id' => $counterId, 'type' => 'credit', 'amount' => $amount, 'description' => $data['reason'] ?? "Debit Note {$noteNumber}"],
                ];
            }

            $entry = app(LedgerEngine::class)->createJournalEntry([
                'date'        => $date,
                'reference'   => $noteNumber,
                'type'        => JvType::ADJUSTMENT->value,
                'description' => $data['reason'] ?? strtoupper($type) . " {$noteNumber}",
                'sbu_code'    => $data['sbu_code'] ?? null,
                'currency'    => $data['currency'] ?? config('accounting.currency', 'LKR'),
                'created_by'  => $data['created_by'] ?? null,
                'lines'       => $lines,
            ]);
            $entry->post();

            $note = CreditDebitNote::create([
                'note_number'        => $noteNumber,
                'type'               => $type,
                'date'               => $date,
                'partnerable_type'   => $data['partnerable_type'],
                'partnerable_id'     => $data['partnerable_id'],
                'control_account_id' => $controlId,
                'counter_account_id' => $counterId,
                'total_amount'       => $amount,
                'allocated_amount'   => 0.00,
                'remaining_amount'   => $amount,
                'currency'           => $data['currency'] ?? config('accounting.currency', 'LKR'),
                'exchange_rate'      => (float) ($data['exchange_rate'] ?? 1.0),
                'reason'             => $data['reason'] ?? null,
                'status'             => 'issued',
                'journal_entry_id'   => $entry->id,
                'sbu_code'           => $data['sbu_code'] ?? null,
                'metadata'           => $data['metadata'] ?? null,
            ]);

            if (!empty($data['allocations']) && is_array($data['allocations'])) {
                foreach ($data['allocations'] as $alloc) {
                    $this->allocateToLine($note->id, (int) $alloc['target_journal_entry_line_id'], (float) $alloc['amount'], $alloc['notes'] ?? null);
                }
            }

            return $note->fresh(['journalEntry', 'allocations']);
        });
    }
}
