<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Commercial\Models\Plan;
use App\Domain\Commercial\Models\PlanVersion;
use App\Domain\Commercial\Models\Subscription;
use App\Domain\Commercial\Models\SubscriptionReminder;
use App\Domain\Commercial\SubscriptionMaintenanceService;
use App\Domain\Tenancy\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ProvisionsTenants;
use Tests\TestCase;

/**
 * Spec §17/§18/§34 — scheduled subscription lifecycle automation: grace and
 * expiration policies, trial expiry, and once-only renewal reminders.
 */
class SubscriptionMaintenanceTest extends TestCase
{
    use ProvisionsTenants, RefreshDatabase;

    private function service(): SubscriptionMaintenanceService
    {
        return app(SubscriptionMaintenanceService::class);
    }

    private function version(int $graceDays = 0, int $trialDays = 14): PlanVersion
    {
        $plan = Plan::create(['key' => 'maint-'.uniqid(), 'name' => 'Maint Plan', 'is_active' => true]);

        return $plan->versions()->create([
            'version' => 1, 'state' => 'published', 'currency' => 'ETB',
            'price_minor' => 100000, 'billing_period' => 'monthly',
            'trial_days' => $trialDays, 'grace_days' => $graceDays,
        ]);
    }

    private function subscription(Tenant $tenant, PlanVersion $version, array $attrs): Subscription
    {
        return $this->withinTenant($tenant, fn () => Subscription::create(array_merge(
            ['plan_version_id' => $version->id],
            $attrs,
        )));
    }

    public function test_active_past_period_within_grace_moves_to_grace(): void
    {
        $tenant = $this->makeTenant('grace-win');
        $version = $this->version(graceDays: 7);
        $sub = $this->subscription($tenant, $version, ['state' => 'active', 'current_period_end' => now()->subDay()]);

        $this->service()->sweepDue();

        $this->assertSame('grace', $sub->fresh()->state);
    }

    public function test_active_past_grace_expires(): void
    {
        $tenant = $this->makeTenant('no-grace');
        $version = $this->version(graceDays: 0);
        $sub = $this->subscription($tenant, $version, ['state' => 'active', 'current_period_end' => now()->subDay()]);

        $this->service()->sweepDue();

        $this->assertSame('expired', $sub->fresh()->state);
    }

    public function test_grace_past_window_expires(): void
    {
        $tenant = $this->makeTenant('grace-end');
        $version = $this->version(graceDays: 3);
        $sub = $this->subscription($tenant, $version, ['state' => 'grace', 'current_period_end' => now()->subDays(10)]);

        $this->service()->sweepDue();

        $this->assertSame('expired', $sub->fresh()->state);
    }

    public function test_elapsed_trial_expires(): void
    {
        $tenant = $this->makeTenant('trial-end');
        $version = $this->version();
        $sub = $this->subscription($tenant, $version, ['state' => 'trial', 'trial_ends_at' => now()->subDay()]);

        $this->service()->sweepDue();

        $this->assertSame('expired', $sub->fresh()->state);
    }

    public function test_current_subscription_is_untouched(): void
    {
        $tenant = $this->makeTenant('current');
        $version = $this->version();
        $sub = $this->subscription($tenant, $version, ['state' => 'active', 'current_period_end' => now()->addMonth()]);

        $this->service()->sweepDue();

        $this->assertSame('active', $sub->fresh()->state);
    }

    public function test_renewal_reminders_fire_once_at_lead_time(): void
    {
        $tenant = $this->makeTenant('remind');
        $version = $this->version();
        $sub = $this->subscription($tenant, $version, ['state' => 'active', 'current_period_end' => now()->addDays(7)]);

        $first = $this->service()->generateRenewalReminders([7]);
        $second = $this->service()->generateRenewalReminders([7]);

        $this->assertSame(1, $first);
        $this->assertSame(0, $second); // idempotent
        $this->assertSame(1, SubscriptionReminder::acrossTenants()->where('subscription_id', $sub->id)->count());
    }

    public function test_renewal_invoice_is_open(): void
    {
        $tenant = $this->makeTenant('renew');
        $version = $this->version();
        $sub = $this->subscription($tenant, $version, ['state' => 'active', 'current_period_end' => now()->addDay()]);

        $invoice = $this->service()->createRenewalInvoice($sub);

        $this->assertSame('open', $invoice->status);
        $this->assertSame($version->id, $invoice->plan_version_id);
    }

    public function test_command_runs(): void
    {
        $this->artisan('betanor:subscription-maintenance')->assertSuccessful();
    }
}
