<?php

namespace Nml\FinCore\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CreditDebitNoteAllocation extends Model
{
    protected $fillable = [
        'note_id',
        'target_journal_entry_line_id',
        'allocated_amount',
        'allocated_at',
        'notes',
    ];

    protected $casts = [
        'allocated_amount' => 'float',
        'allocated_at'     => 'datetime',
    ];

    public function getTable(): string
    {
        return config('accounting.table_prefix', 'fincore_') . 'credit_debit_note_allocations';
    }

    public function note(): BelongsTo
    {
        return $this->belongsTo(CreditDebitNote::class, 'note_id');
    }

    public function targetLine(): BelongsTo
    {
        return $this->belongsTo(JournalEntryLine::class, 'target_journal_entry_line_id');
    }
}
