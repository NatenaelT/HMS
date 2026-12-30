<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Commercial\Exceptions\CheckoutException;
use App\Domain\Commercial\Models\Plan;
use App\Domain\Commercial\Models\PlanVersion;
use App\Domain\Commercial\Models\ScheduledPlanChange;
use App\Domain\Commercial\Models\Subscription;
use App\Domain\Commercial\PlanChangeService;
use App\Domain\Commercial\QuotaService;
use App\Domain\Tenancy\Models\Tenant;
use Database\Seeders\CommercialCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ProvisionsTenants;
use Tests\TestCase;

/**
 * Spec §19/§20 — prorated upgrades (activate on payment) and usage-validated
 * downgrades that take effect at period end and never delete data.
 */
class PlanChangeTest extends TestCase
{
    use ProvisionsTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CommercialCatalogSeeder::class);
    }

    private function service(): PlanChangeService
    {
        return app(PlanChangeService::class);
    }

    private function version(string $planKey): PlanVersion
    {
        return Plan::where('key', $planKey)->firstOrFail()->versions()->where('version', 1)->firstOrFail();
    }

    private function subscribe(Tenant $tenant, string $planKey, array $attrs = []): Subscription
    {
        return $this->withinTenant($tenant, fn () => Subscription::create(array_merge([
            'plan_version_id' => $this->version($planKey)->id,
            'state' => 'active',
            'current_period_end' => now()->addDays(30),
        ], $attrs)));
    }

    public function test_upgrade_preview_is_prorated(): void
    {
        $tenant = $this->makeTenant('upg');
        $sub = $this->subscribe($tenant, 'restaurant_lite');

        $preview = $this->service()->preview($sub, $this->version('restaurant_pro'));

        $this->assertSame('upgrade', $preview['direction']);
        $this->assertGreaterThan(0, $preview['proration_minor']);
        $this->assertSame([], $preview['violations']);
    }

    public function test_start_upgrade_creates_a_proration_invoice(): void
    {
        $tenant = $this->makeTenant('upg2');
        $sub = $this->subscribe($tenant, 'restaurant_lite');
        $pro = $this->version('restaurant_pro');

        $invoice = $this->service()->startUpgrade($sub, $pro);

        $this->assertNotNull($invoice);
        $this->assertSame('open', $invoice->status);
        $this->assertSame($pro->id, $invoice->plan_version_id);
        $this->assertGreaterThan(0, (int) $invoice->amount_minor);
    }

    public function test_zero_proration_upgrade_applies_immediately(): void
    {
        $tenant = $this->makeTenant('upg0');
        // Period already ended -> 0 remaining days -> nothing to charge.
        $sub = $this->subscribe($tenant, 'restaurant_lite', ['current_period_end' => now()->subDay()]);
        $pro = $this->version('restaurant_pro');

        $invoice = $this->service()->startUpgrade($sub, $pro);

        $this->assertNull($invoice);
        $this->assertSame($pro->id, $sub->fresh()->plan_version_id);
    }

    public function test_downgrade_blocked_when_usage_exceeds_target(): void
    {
        $tenant = $this->makeTenant('dwn');
        $sub = $this->subscribe($tenant, 'restaurant_pro');
        // restaurant_lite caps active_staff at 10; use 12.
        app(QuotaService::class)->recordEvent($tenant, 'active_staff', 'seed-staff', 12);

        $violations = $this->service()->downgradeViolations($sub, $this->version('restaurant_lite'));
        $this->assertNotEmpty($violations);

        $this->expectException(CheckoutException::class);
        $this->service()->scheduleDowngrade($sub, $this->version('restaurant_lite'));
    }

    public function test_downgrade_scheduled_for_period_end_when_within_limits(): void
    {
        $tenant = $this->makeTenant('dwn2');
        $sub = $this->subscribe($tenant, 'restaurant_pro');
        app(QuotaService::class)->recordEvent($tenant, 'active_staff', 'seed-staff', 3);

        $change = $this->service()->scheduleDowngrade($sub, $this->version('restaurant_lite'), 'cost');

        $this->assertSame(ScheduledPlanChange::STATUS_PENDING, $change->status);
        $this->assertSame($this->version('restaurant_pro')->id, $sub->fresh()->plan_version_id); // unchanged yet
    }

    public function test_apply_due_applies_a_scheduled_change(): void
    {
        $tenant = $this->makeTenant('dwn3');
        // Period ended -> effective date is now -> due immediately.
        $sub = $this->subscribe($tenant, 'restaurant_pro', ['current_period_end' => now()->subDay()]);
        $lite = $this->version('restaurant_lite');

        $this->service()->scheduleDowngrade($sub, $lite);
        $applied = $this->service()->applyDue(now()->addMinute());

        $this->assertSame(1, $applied);
        $this->assertSame($lite->id, $sub->fresh()->plan_version_id);
    }
}
