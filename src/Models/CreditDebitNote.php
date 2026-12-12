<?php

namespace Nml\FinCore\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CreditDebitNote extends Model
{
    protected $fillable = [
        'note_number',
        'type',
        'date',
        'partnerable_type',
        'partnerable_id',
        'control_account_id',
        'counter_account_id',
        'total_amount',
        'allocated_amount',
        'remaining_amount',
        'currency',
        'exchange_rate',
        'reason',
        'status',
        'journal_entry_id',
        'sbu_code',
        'metadata',
    ];

    protected $casts = [
        'date'             => 'date',
        'total_amount'     => 'float',
        'allocated_amount' => 'float',
        'remaining_amount' => 'float',
        'exchange_rate'    => 'float',
        'metadata'         => 'array',
    ];

    public function getTable(): string
    {
        return config('accounting.table_prefix', 'fincore_') . 'credit_debit_notes';
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(CreditDebitNoteAllocation::class, 'note_id');
    }
}
