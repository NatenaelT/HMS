<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Crm\Models\Customer;
use App\Domain\Messaging\Contracts\MessageTransport;
use App\Domain\Messaging\Models\OutboxMessage;
use App\Domain\Messaging\Services\NotificationService;
use App\Domain\Messaging\Transport\SimulatedTransport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ProvisionsTenants;
use Tests\TestCase;

/**
 * Phase 8 / CRM-03 end to end — guest messaging honours consent, records every
 * outcome in the outbox, is idempotent, and delivers only through the bound
 * (simulated) transport. Marketing without consent is suppressed, never sent.
 */
class MessagingOutboxTest extends TestCase
{
    use ProvisionsTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        // Default binding is the simulator; make it explicit for the suite.
        $this->app->bind(MessageTransport::class, SimulatedTransport::class);
    }

    public function test_marketing_without_consent_is_suppressed_not_sent(): void
    {
        $tenant = $this->makeTenant('msg_a');

        $this->withinTenant($tenant, function () use ($tenant) {
            $customer = Customer::create([
                'tenant_id' => $tenant->id, 'name' => 'No Ads',
                'email' => 'noads@example.com', 'consent_marketing' => false,
            ]);

            $message = app(NotificationService::class)->queueForCustomer(
                $customer, 'marketing', 'email', 'Big sale!', 'promo:1', 'Sale',
            );

            $this->assertTrue($message->wasSuppressed());
            $this->assertFalse($message->wasSent());
            $this->assertNull($message->sent_at);
        });
    }

    public function test_service_message_is_sent_through_simulator(): void
    {
        $tenant = $this->makeTenant('msg_b');

        $this->withinTenant($tenant, function () use ($tenant) {
            $customer = Customer::create([
                'tenant_id' => $tenant->id, 'name' => 'Guest',
                'email' => 'guest@example.com', 'consent_service' => true,
            ]);

            $message = app(NotificationService::class)->queueForCustomer(
                $customer, 'service', 'email', 'Your booking is confirmed.', 'booking:1',
            );

            $this->assertTrue($message->wasSent());
            $this->assertNotNull($message->sent_at);
        });
    }

    public function test_marketing_with_consent_is_sent(): void
    {
        $tenant = $this->makeTenant('msg_c');

        $this->withinTenant($tenant, function () use ($tenant) {
            $customer = Customer::create([
                'tenant_id' => $tenant->id, 'name' => 'Opted In',
                'email' => 'opt@example.com', 'consent_marketing' => true,
            ]);

            $message = app(NotificationService::class)->queueForCustomer(
                $customer, 'marketing', 'email', 'News', 'news:1', 'Newsletter',
            );

            $this->assertTrue($message->wasSent());
        });
    }

    public function test_queueing_is_idempotent_on_source_key(): void
    {
        $tenant = $this->makeTenant('msg_d');

        $this->withinTenant($tenant, function () {
            $service = app(NotificationService::class);

            $first = $service->queueServiceToAddress('email', 'a@example.com', 'Hi', 'once:1');
            $second = $service->queueServiceToAddress('email', 'a@example.com', 'Hi', 'once:1');

            $this->assertSame($first->id, $second->id);
            $this->assertSame(1, OutboxMessage::query()->count());
        });
    }

    public function test_missing_address_fails_rather_than_sending(): void
    {
        $tenant = $this->makeTenant('msg_e');

        $this->withinTenant($tenant, function () use ($tenant) {
            $customer = Customer::create([
                'tenant_id' => $tenant->id, 'name' => 'No Email',
                'email' => null, 'consent_service' => true,
            ]);

            $message = app(NotificationService::class)->queueForCustomer(
                $customer, 'service', 'email', 'Hello', 'svc:1',
            );

            $this->assertSame(OutboxMessage::STATUS_FAILED, $message->status);
        });
    }
}
