<?php

namespace Nml\FinCore\Models;

use Illuminate\Database\Eloquent\Model;

class VendorTaxProfile extends Model
{
    protected $fillable = [
        'partnerable_type',
        'partnerable_id',
        'vendor_name',
        'tin',
        'classification',
        'w9_status',
        'statutory_threshold',
        'is_reportable',
    ];

    protected $casts = [
        'statutory_threshold' => 'float',
        'is_reportable'       => 'boolean',
    ];

    public function getTable(): string
    {
        return config('accounting.table_prefix', 'fincore_') . 'vendor_tax_profiles';
    }
}
