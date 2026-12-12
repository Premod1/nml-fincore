<?php

namespace Nml\FinCore\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BudgetCommitment extends Model
{
    protected $fillable = [
        'reference',
        'account_id',
        'year',
        'month',
        'sbu_code',
        'amount',
        'status',
        'description',
        'sourceable_type',
        'sourceable_id',
    ];

    protected $casts = [
        'year'   => 'integer',
        'month'  => 'integer',
        'amount' => 'float',
    ];

    public function getTable(): string
    {
        return config('accounting.table_prefix', 'fincore_') . 'budget_commitments';
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }
}
