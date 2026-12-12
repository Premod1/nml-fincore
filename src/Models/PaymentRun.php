<?php

namespace Nml\FinCore\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PaymentRun extends Model
{
    protected $fillable = [
        'run_number',
        'payment_date',
        'cutoff_date',
        'bank_account_id',
        'ap_account_id',
        'format',
        'total_amount',
        'item_count',
        'status',
        'journal_entry_id',
        'file_content',
        'currency',
        'sbu_code',
    ];

    protected $casts = [
        'payment_date' => 'date',
        'cutoff_date'  => 'date',
        'total_amount' => 'float',
        'item_count'   => 'integer',
    ];

    public function getTable(): string
    {
        return config('accounting.table_prefix', 'fincore_') . 'payment_runs';
    }

    public function items(): HasMany
    {
        return $this->hasMany(PaymentRunItem::class);
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }
}
