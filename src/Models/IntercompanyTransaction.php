<?php

namespace Nml\FinCore\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IntercompanyTransaction extends Model
{
    protected $fillable = [
        'reference',
        'date',
        'source_entity_id',
        'target_entity_id',
        'transaction_type',
        'amount',
        'currency',
        'exchange_rate',
        'source_journal_entry_id',
        'target_journal_entry_id',
        'due_from_account_id',
        'due_to_account_id',
        'source_counter_account_id',
        'target_counter_account_id',
        'is_eliminated',
        'status',
        'description',
        'metadata',
    ];

    protected $casts = [
        'date'          => 'date',
        'amount'        => 'float',
        'exchange_rate' => 'float',
        'is_eliminated' => 'boolean',
        'metadata'      => 'array',
    ];

    public function getTable(): string
    {
        return config('accounting.table_prefix', 'fincore_') . 'intercompany_transactions';
    }

    public function sourceEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class, 'source_entity_id');
    }

    public function targetEntity(): BelongsTo
    {
        return $this->belongsTo(LegalEntity::class, 'target_entity_id');
    }

    public function sourceJournalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'source_journal_entry_id');
    }

    public function targetJournalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'target_journal_entry_id');
    }
}
