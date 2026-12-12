<?php

namespace Nml\FinCore\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Nml\FinCore\Enums\RecognitionLineStatus;
use Nml\FinCore\Enums\RecognitionMethod;
use Nml\FinCore\Enums\RecognitionScheduleStatus;
use Nml\FinCore\Enums\RecognitionType;

class RecognitionSchedule extends Model
{
    protected $fillable = [
        'code',
        'name',
        'type',
        'method',
        'status',
        'deferred_account_id',
        'pnl_account_id',
        'total_amount',
        'recognized_amount',
        'remaining_amount',
        'currency',
        'exchange_rate',
        'start_date',
        'end_date',
        'watermark_date',
        'sbu_code',
        'sourceable_type',
        'sourceable_id',
        'partnerable_type',
        'partnerable_id',
        'terminated_at',
        'termination_reason',
        'metadata',
        'created_by',
    ];

    protected $casts = [
        'type'              => RecognitionType::class,
        'method'            => RecognitionMethod::class,
        'status'            => RecognitionScheduleStatus::class,
        'total_amount'      => 'float',
        'recognized_amount' => 'float',
        'remaining_amount'  => 'float',
        'exchange_rate'     => 'float',
        'start_date'        => 'date',
        'end_date'          => 'date',
        'watermark_date'    => 'date',
        'terminated_at'     => 'date',
        'metadata'          => 'array',
    ];

    public function getTable(): string
    {
        return config('accounting.table_prefix', 'fincore_') . 'recognition_schedules';
    }

    public function lines(): HasMany
    {
        return $this->hasMany(RecognitionScheduleLine::class, 'schedule_id')->orderBy('sequence');
    }

    public function pendingLines(): HasMany
    {
        return $this->lines()->where('status', RecognitionLineStatus::PENDING->value);
    }

    public function postedLines(): HasMany
    {
        return $this->lines()->where('status', RecognitionLineStatus::POSTED->value);
    }

    public function deferredAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'deferred_account_id');
    }

    public function pnlAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'pnl_account_id');
    }

    public function sourceable(): MorphTo
    {
        return $this->morphTo();
    }

    public function partnerable(): MorphTo
    {
        return $this->morphTo();
    }

    public function isDeferredRevenue(): bool
    {
        return $this->type === RecognitionType::DEFERRED_REVENUE;
    }

    public function isPrepaidExpense(): bool
    {
        return $this->type === RecognitionType::PREPAID_EXPENSE;
    }

    public function getCompletionPercentageAttribute(): float
    {
        if ($this->total_amount <= 0) {
            return 0.0;
        }

        return round(($this->recognized_amount / $this->total_amount) * 100, 2);
    }
}
