<?php

namespace Nml\FinCore\Tests\Unit;

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Nml\FinCore\Enums\AccountType;
use Nml\FinCore\Events\BudgetExceeded;
use Nml\FinCore\Events\JournalEntryPosted;
use Nml\FinCore\Facades\FinCore;
use Nml\FinCore\Models\Account;
use Nml\FinCore\Services\WebhookDispatcherEngine;
use Nml\FinCore\Tests\TestCase;

class WebhookDispatcherTest extends TestCase
{
    public function test_dispatches_domain_event_and_signed_hmac_webhook_with_retry_queue(): void
    {
        Event::fake([JournalEntryPosted::class, BudgetExceeded::class]);

        Http::fake([
            'https://erp.example.com/webhooks/accounting' => Http::sequence()
                ->push(['error' => 'Temporary outage'], 500)
                ->push(['ok' => true], 200),
        ]);

        $endpoint = FinCore::registerWebhook([
            'name'        => 'ERP Billing Sync',
            'url'         => 'https://erp.example.com/webhooks/accounting',
            'secret'      => 'super-secret-signing-key',
            'events'      => ['JournalEntryPosted', 'BudgetExceeded'],
            'max_retries' => 3,
        ]);

        $bank = Account::create(['code' => '1100', 'name' => 'Bank', 'type' => AccountType::ASSET->value, 'subtype' => 'bank']);
        $sales = Account::create(['code' => '4000', 'name' => 'Sales', 'type' => AccountType::REVENUE->value, 'subtype' => 'operating_revenue']);

        // Posting entry dispatches JournalEntryPosted + attempts webhook delivery (1st call fails 500)
        FinCore::createJournalEntry(['date' => '2026-06-15', 'lines' => [
            ['account_id' => $bank->id, 'type' => 'debit', 'amount' => 12000.00],
            ['account_id' => $sales->id, 'type' => 'credit', 'amount' => 12000.00],
        ]])->post();

        Event::assertDispatched(JournalEntryPosted::class);

        $statsBefore = FinCore::getWebhookDeliveryStats();
        $this->assertEquals(1, $statsBefore['failed']);
        $this->assertEquals(0, $statsBefore['delivered']);

        // Verify HMAC signature on recorded delivery
        $delivery = $endpoint->deliveries()->first();
        $engine = new WebhookDispatcherEngine();
        $this->assertTrue($engine->verifySignature(
            json_encode($delivery->payload, JSON_UNESCAPED_SLASHES),
            'super-secret-signing-key',
            $delivery->signature
        ));

        // Retry queue succeeds on 2nd attempt (200 OK)
        $retry = FinCore::retryFailedWebhooks();
        $this->assertEquals(1, $retry['retried_count']);
        $this->assertEquals(1, $retry['succeeded_count']);

        $statsAfter = FinCore::getWebhookDeliveryStats();
        $this->assertEquals(1, $statsAfter['delivered']);
        $this->assertEquals(0, $statsAfter['failed']);
    }
}
