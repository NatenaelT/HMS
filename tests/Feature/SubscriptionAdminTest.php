<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Commercial\Models\Plan;
use App\Domain\Commercial\Models\Subscription;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Subscription administration (brief §11). Covers upgrade/downgrade, grace
 * extension, state transitions, open-invoice generation (never auto-paid) and
 * cross-privilege protection (AT-07, AT-20, AT-22).
 */
class SubscriptionAdminTest extends TestCase
{
    use RefreshDatabase;

    private string $adminBase = 'http://hospitality-admin.betanor.et';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function admin(): User
    {
        return User::where('email', 'platform@betanor.test')->firstOrFail();
    }

    private function tenantOwner(): User
    {
        return User::where('email', 'owner@addisgrand.test')->firstOrFail();
    }

    private function aSubscription(): Subscription
    {
        return Subscription::acrossTenants()->firstOrFail();
    }

    private function publishedVersionOtherThan(int $planVersionId): int
    {
        $plan = Plan::with(['versions' => fn ($q) => $q->where('state', 'published')])->get()
            ->flatMap->versions->firstWhere('id', '!=', $planVersionId);

        return $plan->id;
    }

    public function test_index_and_show_render_for_platform_admin(): void
    {
        $sub = $this->aSubscription();
        $this->actingAs($this->admin())->get($this->adminBase.'/platform/subscriptions')->assertOk()->assertSee('Subscriptions');
        $this->actingAs($this->admin())->get($this->adminBase.'/platform/subscriptions/'.$sub->id)->assertOk()->assertSee('Overview');
    }

    public function test_admin_can_change_plan_upgrade_downgrade(): void
    {
        $sub = $this->aSubscription();
        $target = $this->publishedVersionOtherThan($sub->plan_version_id);

        $this->actingAs($this->admin())
            ->post($this->adminBase.'/platform/subscriptions/'.$sub->id.'/plan', ['plan_version_id' => $target, 'reason' => 'customer upgrade'])
            ->assertRedirect();

        $this->assertSame($target, $sub->fresh()->plan_version_id);
        $this->assertDatabaseHas('audit_events', ['action' => 'platform.subscription.plan_changed']);
    }

    public function test_assigning_a_draft_version_is_rejected(): void
    {
        $sub = $this->aSubscription();
        $plan = Plan::firstOrFail();
        $draft = $plan->versions()->create(['version' => 99, 'state' => 'draft', 'currency' => 'ETB', 'price_minor' => 100]);

        $this->actingAs($this->admin())
            ->post($this->adminBase.'/platform/subscriptions/'.$sub->id.'/plan', ['plan_version_id' => $draft->id])
            ->assertStatus(422);
    }

    public function test_admin_can_extend_grace_and_change_state(): void
    {
        $sub = $this->aSubscription();

        $this->actingAs($this->admin())
            ->post($this->adminBase.'/platform/subscriptions/'.$sub->id.'/grace', ['days' => 10, 'reason' => 'late payment'])
            ->assertRedirect();
        $this->assertSame('grace', $sub->fresh()->state);
        $this->assertTrue($sub->fresh()->current_period_end->isFuture());

        $this->actingAs($this->admin())
            ->post($this->adminBase.'/platform/subscriptions/'.$sub->id.'/state', ['state' => 'suspended', 'reason' => 'non-payment'])
            ->assertRedirect();
        $this->assertSame('suspended', $sub->fresh()->state);
        $this->assertDatabaseHas('audit_events', ['action' => 'platform.subscription.state_changed']);
    }

    public function test_generated_invoice_is_open_not_paid(): void
    {
        $sub = $this->aSubscription();

        $this->actingAs($this->admin())
            ->post($this->adminBase.'/platform/subscriptions/'.$sub->id.'/invoice')
            ->assertRedirect();

        $this->assertDatabaseHas('billing_invoices', ['tenant_id' => $sub->tenant_id, 'status' => 'open']);
        $this->assertDatabaseMissing('billing_invoices', ['tenant_id' => $sub->tenant_id, 'status' => 'paid']);
        $this->assertDatabaseHas('audit_events', ['action' => 'platform.subscription.invoice_generated']);
    }

    public function test_tenant_user_cannot_administer_subscriptions(): void
    {
        $sub = $this->aSubscription();
        $this->actingAs($this->tenantOwner())->get($this->adminBase.'/platform/subscriptions')->assertForbidden();
        $this->actingAs($this->tenantOwner())
            ->post($this->adminBase.'/platform/subscriptions/'.$sub->id.'/state', ['state' => 'active'])
            ->assertForbidden();
    }
}
