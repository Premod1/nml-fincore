<?php

namespace Nml\FinCore\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentRunItem extends Model
{
    protected $fillable = [
        'payment_run_id',
        'vendor_name',
        'vendor_account',
        'routing_or_bic',
        'partnerable_type',
        'partnerable_id',
        'amount',
        'reference',
    ];

    protected $casts = [
        'amount' => 'float',
    ];

    public function getTable(): string
    {
        return config('accounting.table_prefix', 'fincore_') . 'payment_run_items';
    }

    public function paymentRun(): BelongsTo
    {
        return $this->belongsTo(PaymentRun::class);
    }
}
