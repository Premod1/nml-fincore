<?php

namespace Nml\FinCore\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Nml\FinCore\Enums\SegmentDimension;

class SegmentBudget extends Model
{
    protected $fillable = [
        'account_id',
        'dimension',
        'segment_code',
        'year',
        'month',
        'amount',
        'sbu_code',
    ];

    protected $casts = [
        'dimension' => SegmentDimension::class,
        'year'      => 'integer',
        'month'     => 'integer',
        'amount'    => 'float',
    ];

    public function getTable(): string
    {
        return config('accounting.table_prefix', 'fincore_') . 'segment_budgets';
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }
}
