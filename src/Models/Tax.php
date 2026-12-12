<?php

namespace Nml\FinCore\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Tax extends Model
{
    protected $fillable = [
        'name',
        'code',
        'rate',
        'tax_category',
        'is_compound',
        'compound_order',
        'account_id',
        'reverse_charge_account_id',
        'is_active',
    ];

    protected $casts = [
        'rate'           => 'float',
        'is_compound'    => 'boolean',
        'compound_order' => 'integer',
        'is_active'      => 'boolean',
    ];

    public function getTable()
    {
        return config('accounting.table_prefix', 'fincore_') . 'taxes';
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }
}
