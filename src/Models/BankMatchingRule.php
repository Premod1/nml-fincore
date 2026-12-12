<?php

namespace Nml\FinCore\Models;

use Illuminate\Database\Eloquent\Model;

class BankMatchingRule extends Model
{
    protected $fillable = [
        'name',
        'priority',
        'match_reference',
        'amount_tolerance',
        'date_window_days',
        'narration_regex',
        'target_partnerable_type',
        'target_partnerable_id',
        'min_confidence',
        'is_active',
    ];

    protected $casts = [
        'priority'         => 'integer',
        'match_reference'  => 'boolean',
        'amount_tolerance' => 'float',
        'date_window_days' => 'integer',
        'min_confidence'   => 'integer',
        'is_active'        => 'boolean',
    ];

    public function getTable(): string
    {
        return config('accounting.table_prefix', 'fincore_') . 'bank_matching_rules';
    }
}
