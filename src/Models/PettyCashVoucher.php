<?php

namespace Nml\FinCore\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PettyCashVoucher extends Model
{
    protected $fillable = [
        'fund_id',
        'voucher_number',
        'date',
        'expense_account_id',
        'amount',
        'payee',
        'receipt_reference',
        'description',
        'journal_entry_id',
        'is_replenished',
    ];

    protected $casts = [
        'date'           => 'date',
        'amount'         => 'float',
        'is_replenished' => 'boolean',
    ];

    public function getTable(): string
    {
        return config('accounting.table_prefix', 'fincore_') . 'petty_cash_vouchers';
    }

    public function fund(): BelongsTo
    {
        return $this->belongsTo(PettyCashFund::class, 'fund_id');
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }
}
