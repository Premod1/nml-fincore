<?php

namespace Nml\FinCore\Models;

use Illuminate\Database\Eloquent\Model;

class LegalEntity extends Model
{
    protected $fillable = [
        'code',
        'name',
        'functional_currency',
        'sbu_code',
        'is_active',
        'metadata',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'metadata'  => 'array',
    ];

    public function getTable(): string
    {
        return config('accounting.table_prefix', 'fincore_') . 'legal_entities';
    }
}
