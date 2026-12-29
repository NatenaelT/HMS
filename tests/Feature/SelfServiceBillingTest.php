<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Billing\Gateways\ChapaSimulatorGateway;
use App\Domain\Billing\Models\PaymentAttempt;
use App\Domain\Commercial\Models\PlanVersion;
use App\Domain\Commercial\Models\Subscription;
use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ProvisionsTenants;
use Tests\TestCase;

/**
 * Tenant self-service subscription: an owner views plans, opens checkout, and
 * the plan activates only after server-side verification (BIL, AT-16).
 */
class SelfServiceBillingTest extends TestCase
{
    use ProvisionsTenants, RefreshDatabase;

    private string $base = 'http://addisgrand.betanor.et';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        ChapaSimulatorGateway::reset();
    }

    private function owner(): User
    {
        return User::where('email', 'owner@addisgrand.test')->firstOrFail();
    }

    private function tenant(): Tenant
    {
        return Tenant::where('slug', 'addisgrand')->firstOrFail();
    }

    public function test_owner_sees_the_billing_page_with_plans(): void
    {
        $this->actingAs($this->owner())->get($this->base.'/billing')
            ->assertOk()
            ->assertSee('Subscription');
    }

    public function test_checkout_creates_an_invoice_and_redirects_to_hosted_checkout(): void
    {
        $version = PlanVersion::where('state', 'published')->firstOrFail();

        $response = $this->actingAs($this->owner())
            ->post($this->base.'/billing/checkout', ['plan_version_id' => $version->id]);

        $response->assertRedirect();
        $this->assertStringContainsString('/_sim/chapa/checkout', $response->headers->get('Location'));

        $this->assertDatabaseHas('billing_invoices', [
            'tenant_id' => $this->tenant()->id,
            'plan_version_id' => $version->id,
            'status' => 'open',
        ]);
    }

    public function test_simulated_payment_activates_the_chosen_plan(): void
    {
        $currentVersionId = Subscription::acrossTenants()->where('tenant_id', $this->tenant()->id)->value('plan_version_id');
        $version = PlanVersion::where('state', 'published')->where('id', '!=', (int) $currentVersionId)->first()
            ?? PlanVersion::where('state', 'published')->firstOrFail();

        // 1) Owner opens checkout.
        $this->actingAs($this->owner())
            ->post($this->base.'/billing/checkout', ['plan_version_id' => $version->id])
            ->assertRedirect();

        $attempt = PaymentAttempt::where('tenant_id', $this->tenant()->id)->latest()->firstOrFail();

        // 2) The simulator posts a correctly-signed webhook (as pressing "pay" does).
        $this->post('http://hospitality.betanor.et/_sim/chapa/pay', ['tx_ref' => $attempt->tx_ref]);

        // 3) Verified server-side → subscription points at the chosen version.
        $this->assertDatabaseHas('subscriptions', [
            'tenant_id' => $this->tenant()->id,
            'plan_version_id' => $version->id,
            'state' => 'active',
        ]);
        $this->assertDatabaseHas('billing_invoices', ['tenant_id' => $this->tenant()->id, 'status' => 'paid']);
    }

    public function test_return_page_reports_verified_state_not_the_redirect(): void
    {
        $version = PlanVersion::where('state', 'published')->firstOrFail();
        $this->actingAs($this->owner())->post($this->base.'/billing/checkout', ['plan_version_id' => $version->id]);
        $attempt = PaymentAttempt::where('tenant_id', $this->tenant()->id)->latest()->firstOrFail();

        // Program the simulator to report "pending": the return page must not claim paid.
        ChapaSimulatorGateway::program($attempt->tx_ref, 'pending');

        $this->actingAs($this->owner())->get($this->base.'/billing/return/'.$attempt->tx_ref)
            ->assertOk()
            ->assertDontSee('is now active');

        $this->assertDatabaseMissing('billing_invoices', [
            'id' => $attempt->billing_invoice_id, 'status' => 'paid',
        ]);
    }

    public function test_a_cashier_cannot_change_the_subscription(): void
    {
        // A POS-only cashier in the hotel tenant has no billing.manage.
        $cashier = $this->makeMember($this->tenant(), 'cashier', 'cashier+addis@test.test');

        $version = PlanVersion::where('state', 'published')->firstOrFail();
        $this->actingAs($cashier)
            ->post($this->base.'/billing/checkout', ['plan_version_id' => $version->id])
            ->assertForbidden();
    }
}
