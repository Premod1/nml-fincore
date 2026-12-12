<?php

namespace Nml\FinCore\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WebhookEndpoint extends Model
{
    protected $fillable = [
        'name',
        'url',
        'secret',
        'events',
        'is_active',
        'max_retries',
        'timeout_seconds',
    ];

    protected $casts = [
        'events'          => 'array',
        'is_active'       => 'boolean',
        'max_retries'     => 'integer',
        'timeout_seconds' => 'integer',
    ];

    public function getTable(): string
    {
        return config('accounting.table_prefix', 'fincore_') . 'webhook_endpoints';
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(WebhookDelivery::class, 'webhook_endpoint_id');
    }

    public function subscribesTo(string $eventName): bool
    {
        $events = $this->events ?? [];
        return in_array('*', $events, true) || in_array($eventName, $events, true);
    }
}
