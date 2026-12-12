<?php

namespace Nml\FinCore\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WebhookDelivery extends Model
{
    protected $fillable = [
        'webhook_endpoint_id',
        'event_name',
        'payload',
        'signature',
        'status',
        'http_status',
        'response_body',
        'attempts',
        'last_attempt_at',
        'next_retry_at',
    ];

    protected $casts = [
        'payload'         => 'array',
        'http_status'     => 'integer',
        'attempts'        => 'integer',
        'last_attempt_at' => 'datetime',
        'next_retry_at'   => 'datetime',
    ];

    public function getTable(): string
    {
        return config('accounting.table_prefix', 'fincore_') . 'webhook_deliveries';
    }

    public function endpoint(): BelongsTo
    {
        return $this->belongsTo(WebhookEndpoint::class, 'webhook_endpoint_id');
    }
}
