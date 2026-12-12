<?php

namespace Nml\FinCore\Services;

use Illuminate\Support\Facades\Http;
use Nml\FinCore\Exceptions\AccountingException;
use Nml\FinCore\Models\WebhookDelivery;
use Nml\FinCore\Models\WebhookEndpoint;

class WebhookDispatcherEngine
{
    public function registerWebhook(array $data): WebhookEndpoint
    {
        if (empty($data['name']) || empty($data['url'])) {
            throw new AccountingException('Webhook name and url are required.');
        }

        return WebhookEndpoint::create([
            'name'            => $data['name'],
            'url'             => $data['url'],
            'secret'          => $data['secret'] ?? bin2hex(random_bytes(32)),
            'events'          => $data['events'] ?? ['*'],
            'is_active'       => $data['is_active'] ?? true,
            'max_retries'     => (int) ($data['max_retries'] ?? 3),
            'timeout_seconds' => (int) ($data['timeout_seconds'] ?? 10),
        ]);
    }

    public function signPayload(string $jsonPayload, string $secret): string
    {
        return hash_hmac('sha256', $jsonPayload, $secret);
    }

    public function verifySignature(string $jsonPayload, string $secret, string $signature): bool
    {
        return hash_equals($this->signPayload($jsonPayload, $secret), $signature);
    }

    /**
     * Dispatch a Laravel domain event and deliver HMAC-SHA256 signed HTTP webhooks
     * to all active subscribed endpoints.
     *
     * @return array<int, WebhookDelivery>
     */
    public function dispatchEvent(string $eventName, array $payload, ?object $laravelEvent = null): array
    {
        if ($laravelEvent !== null) {
            event($laravelEvent);
        }

        $endpoints = WebhookEndpoint::where('is_active', true)->get();
        if ($endpoints->isEmpty()) {
            return [];
        }

        $deliveries = [];
        $envelope = [
            'event'      => $eventName,
            'timestamp'  => now()->toIso8601String(),
            'data'       => $payload,
        ];
        $jsonPayload = json_encode($envelope, JSON_UNESCAPED_SLASHES);

        foreach ($endpoints as $endpoint) {
            if (!$endpoint->subscribesTo($eventName)) {
                continue;
            }

            $signature = $this->signPayload((string) $jsonPayload, $endpoint->secret);
            $delivery = WebhookDelivery::create([
                'webhook_endpoint_id' => $endpoint->id,
                'event_name'          => $eventName,
                'payload'             => $envelope,
                'signature'           => $signature,
                'status'              => 'pending',
                'attempts'            => 0,
            ]);

            $this->attemptDelivery($delivery, $endpoint, (string) $jsonPayload);
            $deliveries[] = $delivery->fresh();
        }

        return $deliveries;
    }

    /**
     * Retry all failed webhook deliveries that have not exceeded their endpoint's max_retries.
     */
    public function retryFailedDeliveries(): array
    {
        $failed = WebhookDelivery::with('endpoint')
            ->where('status', 'failed')
            ->get();

        $retried = 0;
        $succeeded = 0;

        foreach ($failed as $delivery) {
            $endpoint = $delivery->endpoint;
            if (!$endpoint || !$endpoint->is_active || $delivery->attempts >= $endpoint->max_retries) {
                continue;
            }

            $retried++;
            $jsonPayload = json_encode($delivery->payload, JSON_UNESCAPED_SLASHES);
            $this->attemptDelivery($delivery, $endpoint, (string) $jsonPayload);
            if ($delivery->fresh()->status === 'delivered') {
                $succeeded++;
            }
        }

        return [
            'retried_count'   => $retried,
            'succeeded_count' => $succeeded,
        ];
    }

    public function getDeliveryStats(): array
    {
        return [
            'total'     => WebhookDelivery::count(),
            'delivered' => WebhookDelivery::where('status', 'delivered')->count(),
            'failed'    => WebhookDelivery::where('status', 'failed')->count(),
            'pending'   => WebhookDelivery::where('status', 'pending')->count(),
        ];
    }

    protected function attemptDelivery(WebhookDelivery $delivery, WebhookEndpoint $endpoint, string $jsonPayload): void
    {
        $attempts = $delivery->attempts + 1;
        $httpStatus = null;
        $body = null;
        $ok = false;

        try {
            $response = Http::timeout($endpoint->timeout_seconds)
                ->withHeaders([
                    'Content-Type'        => 'application/json',
                    'X-FinCore-Event'     => $delivery->event_name,
                    'X-FinCore-Signature' => $delivery->signature,
                ])
                ->withBody($jsonPayload, 'application/json')
                ->post($endpoint->url);

            $httpStatus = $response->status();
            $body = substr((string) $response->body(), 0, 2000);
            $ok = $response->successful();
        } catch (\Throwable $e) {
            $body = $e->getMessage();
        }

        $delivery->update([
            'status'          => $ok ? 'delivered' : 'failed',
            'http_status'     => $httpStatus,
            'response_body'   => $body,
            'attempts'        => $attempts,
            'last_attempt_at' => now(),
            'next_retry_at'   => $ok || $attempts >= $endpoint->max_retries ? null : now()->addMinutes($attempts * 5),
        ]);
    }
}
