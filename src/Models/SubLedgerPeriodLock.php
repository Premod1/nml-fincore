<?php

namespace Nml\FinCore\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SubLedgerPeriodLock extends Model
{
    protected $fillable = [
        'fiscal_period_id',
        'sub_ledger',
        'status',
        'locked_by',
        'locked_at',
        'reopened_by',
        'reopened_at',
        'notes',
    ];

    protected $casts = [
        'locked_at'   => 'datetime',
        'reopened_at' => 'datetime',
    ];

    public function getTable(): string
    {
        return config('accounting.table_prefix', 'fincore_') . 'sub_ledger_period_locks';
    }

    public function fiscalPeriod(): BelongsTo
    {
        return $this->belongsTo(FiscalPeriod::class);
    }
}
