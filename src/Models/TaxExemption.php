<?php

namespace Nml\FinCore\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TaxExemption extends Model
{
    protected $fillable = [
        'certificate_number',
        'partnerable_type',
        'partnerable_id',
        'tax_id',
        'valid_from',
        'valid_to',
        'reason',
        'is_active',
    ];

    protected $casts = [
        'valid_from' => 'date',
        'valid_to'   => 'date',
        'is_active'  => 'boolean',
    ];

    public function getTable(): string
    {
        return config('accounting.table_prefix', 'fincore_') . 'tax_exemptions';
    }

    public function tax(): BelongsTo
    {
        return $this->belongsTo(Tax::class);
    }
}
