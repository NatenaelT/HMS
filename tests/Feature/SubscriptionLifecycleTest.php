<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Access\Models\AuditEvent;
use App\Domain\Commercial\Exceptions\SubscriptionAdminException;
use App\Domain\Commercial\Models\Plan;
use App\Domain\Commercial\Models\Subscription;
use App\Domain\Commercial\SubscriptionLifecycle;
use App\Domain\Tenancy\Models\Tenant;
use Database\Seeders\CommercialCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ProvisionsTenants;
use Tests\TestCase;

/**
 * Spec §16 — subscription lifecycle state machine. Legal transitions are stamped
 * and audited; illegal jumps are rejected; cancellation/activation timestamps are
 * recorded; transitions stay tenant-scoped.
 */
class SubscriptionLifecycleTest extends TestCase
{
    use ProvisionsTenants, RefreshDatabase;

    private SubscriptionLifecycle $lifecycle;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CommercialCatalogSeeder::class);
        $this->lifecycle = app(SubscriptionLifecycle::class);
    }

    private function subscriptionFor(Tenant $tenant, string $state): Subscription
    {
        $version = Plan::where('key', 'restaurant_lite')->firstOrFail()->versions()->where('version', 1)->firstOrFail();

        return $this->withinTenant($tenant, fn () => Subscription::create([
            'plan_version_id' => $version->id,
            'state' => $state,
            'current_period_end' => now()->addMonth(),
        ]));
    }

    public function test_legal_transition_is_stamped_and_audited(): void
    {
        $tenant = $this->makeTenant('legal');
        $sub = $this->subscriptionFor($tenant, SubscriptionLifecycle::PENDING_PAYMENT);

        $result = $this->lifecycle->transition($sub, SubscriptionLifecycle::ACTIVE, 'verified payment');

        $this->assertSame('active', $result->state);
        $this->assertNotNull($result->activated_at);
        $this->assertNotNull($result->state_changed_at);
        $this->assertDatabaseHas('audit_events', [
            'action' => 'platform.subscription.state_changed',
            'tenant_id' => $tenant->id,
            'resource_id' => (string) $sub->id,
        ]);
    }

    public function test_illegal_transition_is_rejected(): void
    {
        $tenant = $this->makeTenant('illegal');
        $sub = $this->subscriptionFor($tenant, SubscriptionLifecycle::ARCHIVED);

        $this->expectException(SubscriptionAdminException::class);
        $this->lifecycle->transition($sub, SubscriptionLifecycle::ACTIVE);
    }

    public function test_cancellation_stamps_canceled_at(): void
    {
        $tenant = $this->makeTenant('cancel');
        $sub = $this->subscriptionFor($tenant, SubscriptionLifecycle::ACTIVE);

        $result = $this->lifecycle->transition($sub, SubscriptionLifecycle::CANCELED, 'customer request');

        $this->assertSame('canceled', $result->state);
        $this->assertNotNull($result->canceled_at);
        $this->assertTrue($result->isTerminal() === false); // canceled may still re-subscribe
    }

    public function test_no_op_transition_records_nothing(): void
    {
        $tenant = $this->makeTenant('noop');
        $sub = $this->subscriptionFor($tenant, SubscriptionLifecycle::ACTIVE);

        $before = AuditEvent::count();
        $result = $this->lifecycle->transition($sub, SubscriptionLifecycle::ACTIVE);

        $this->assertSame('active', $result->state);
        $this->assertSame($before, AuditEvent::count());
    }

    public function test_transition_matrix(): void
    {
        $l = $this->lifecycle;

        $this->assertTrue($l->canTransition('pending_registration', 'pending_payment'));
        $this->assertTrue($l->canTransition('active', 'grace'));
        $this->assertTrue($l->canTransition('grace', 'suspended'));
        $this->assertTrue($l->canTransition('expired', 'archived'));
        $this->assertTrue($l->canTransition('canceled', 'active'));

        $this->assertFalse($l->canTransition('archived', 'active'));
        $this->assertFalse($l->canTransition('active', 'pending_registration'));
        $this->assertFalse($l->canTransition('trial', 'archived'));
        $this->assertFalse($l->canTransition('active', 'not_a_state'));
    }

    public function test_transition_stays_tenant_scoped(): void
    {
        $tenantA = $this->makeTenant('scope-a');
        $tenantB = $this->makeTenant('scope-b');
        $subA = $this->subscriptionFor($tenantA, SubscriptionLifecycle::ACTIVE);
        $subB = $this->subscriptionFor($tenantB, SubscriptionLifecycle::ACTIVE);

        $this->lifecycle->transition($subA, SubscriptionLifecycle::SUSPENDED, 'A only');

        $this->assertSame('suspended', $subA->fresh()->state);
        $this->assertSame('active', $subB->fresh()->state);

        // Within tenant A's scope, tenant B's subscription is invisible.
        $this->withinTenant($tenantA, function () use ($subB) {
            $this->assertNull(Subscription::find($subB->id));
        });
    }
}
