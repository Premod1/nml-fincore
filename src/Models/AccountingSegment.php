<?php

namespace Nml\FinCore\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Nml\FinCore\Enums\SegmentDimension;

class AccountingSegment extends Model
{
    protected $fillable = [
        'dimension',
        'code',
        'name',
        'parent_id',
        'sbu_code',
        'is_active',
        'metadata',
    ];

    protected $casts = [
        'dimension' => SegmentDimension::class,
        'is_active' => 'boolean',
        'metadata'  => 'array',
    ];

    public function getTable(): string
    {
        return config('accounting.table_prefix', 'fincore_') . 'accounting_segments';
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }
}
