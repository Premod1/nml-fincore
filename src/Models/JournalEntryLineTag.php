<?php

namespace Nml\FinCore\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JournalEntryLineTag extends Model
{
    protected $fillable = [
        'journal_entry_line_id',
        'tag_key',
        'tag_value',
    ];

    public function getTable(): string
    {
        return config('accounting.table_prefix', 'fincore_') . 'journal_entry_line_tags';
    }

    public function line(): BelongsTo
    {
        return $this->belongsTo(JournalEntryLine::class, 'journal_entry_line_id');
    }
}
