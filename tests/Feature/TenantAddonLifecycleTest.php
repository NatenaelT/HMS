<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Billing\SubscriptionBilling;
use App\Domain\Commercial\AddonLifecycleService;
use App\Domain\Commercial\Exceptions\AddonException;
use App\Domain\Commercial\Models\Addon;
use App\Domain\Commercial\Models\Plan;
use App\Domain\Commercial\Models\Subscription;
use App\Domain\Commercial\Models\TenantAddon;
use App\Domain\Commercial\QuotaService;
use App\Domain\Tenancy\Models\Tenant;
use Database\Seeders\AddonSeeder;
use Database\Seeders\CommercialCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ProvisionsTenants;
use Tests\TestCase;

/**
 * Spec §21 — tenant add-on lifecycle. Purchase grants nothing until the invoice
 * is paid; activation is idempotent; an active capacity add-on tops up the
 * matching meter and a module add-on unlocks its feature; cancel revokes at
 * once. Entitlement is tenant-scoped (fail-closed).
 */
class TenantAddonLifecycleTest extends TestCase
{
    use ProvisionsTenants, RefreshDatabase;

    private AddonLifecycleService $lifecycle;

    private QuotaService $quota;

    private SubscriptionBilling $billing;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CommercialCatalogSeeder::class);
        $this->seed(AddonSeeder::class);
        $this->lifecycle = app(AddonLifecycleService::class);
        $this->quota = app(QuotaService::class);
        $this->billing = app(SubscriptionBilling::class);
    }

    private function subscribe(string $slug, string $planKey = 'restaurant_lite'): Tenant
    {
        $tenant = $this->makeTenant($slug);
        $version = Plan::where('key', $planKey)->first()->versions()->where('version', 1)->first();

        $this->withinTenant($tenant, fn () => Subscription::create([
            'plan_version_id' => $version->id,
            'state' => 'active',
            'current_period_end' => now()->addMonth(),
        ]));

        return $tenant;
    }

    private function kdsAddon(): Addon
    {
        return Addon::create([
            'code' => 'kds_module', 'name' => 'Kitchen display module', 'category' => 'module',
            'price_minor' => 90000, 'currency' => 'ETB', 'billing_frequency' => 'monthly',
            'feature_key' => 'kds', 'is_active' => true,
        ]);
    }

    public function test_purchase_grants_nothing_until_payment_then_capacity_rises(): void
    {
        $tenant = $this->subscribe('cafe');
        $addon = Addon::where('code', 'extra_pos')->firstOrFail(); // tops up pos_devices

        // restaurant_lite hard limit for pos_devices is 2.
        $this->assertSame(2, $this->quota->hardLimit($tenant, 'pos_devices'));

        $result = $this->lifecycle->purchase($tenant, $addon, 3);
        $this->assertSame('pending_payment', $result['tenant_addon']->state);
        $this->assertDatabaseHas('billing_invoices', [
            'id' => $result['invoice']->id, 'status' => 'open', 'amount_minor' => 90000,
        ]);

        // Pending purchase grants no entitlement.
        $this->assertSame(2, $this->quota->hardLimit($tenant, 'pos_devices'));

        // Pay the invoice -> activation -> +3 capacity.
        $this->assertTrue($this->billing->settleManual($result['invoice'], 'bank', 'REF-1'));
        $this->assertSame('active', $result['tenant_addon']->refresh()->state);
        $this->assertSame(5, $this->quota->hardLimit($tenant, 'pos_devices'));
    }

    public function test_activation_is_idempotent(): void
    {
        $tenant = $this->subscribe('grill');
        $addon = Addon::where('code', 'extra_pos')->firstOrFail();
        $result = $this->lifecycle->purchase($tenant, $addon, 2);

        $this->assertTrue($this->billing->settleManual($result['invoice'], 'bank', 'REF-2'));
        // A replayed settlement does nothing a second time.
        $this->assertFalse($this->billing->settleManual($result['invoice']->refresh(), 'bank', 'REF-2'));

        $activeCount = $this->withinTenant($tenant, fn () => TenantAddon::where('state', 'active')->count());
        $this->assertSame(1, $activeCount);
        $this->assertSame(4, $this->quota->hardLimit($tenant, 'pos_devices')); // 2 + 2
    }

    public function test_module_addon_unlocks_feature_only_when_active(): void
    {
        $tenant = $this->subscribe('bistro');
        $kds = $this->kdsAddon();

        $this->assertFalse($this->quota->isFeatureEnabled($tenant, 'kds'));

        $result = $this->lifecycle->purchase($tenant, $kds, 1);
        $this->assertFalse($this->quota->isFeatureEnabled($tenant, 'kds')); // pending

        $this->billing->settleManual($result['invoice'], 'bank', 'REF-3');
        $this->assertTrue($this->quota->isFeatureEnabled($tenant, 'kds')); // active
    }

    public function test_cancel_revokes_entitlement_at_once(): void
    {
        $tenant = $this->subscribe('diner');
        $addon = Addon::where('code', 'extra_pos')->firstOrFail();
        $result = $this->lifecycle->purchase($tenant, $addon, 3);
        $this->billing->settleManual($result['invoice'], 'bank', 'REF-4');
        $this->assertSame(5, $this->quota->hardLimit($tenant, 'pos_devices'));

        $this->lifecycle->cancel($tenant, $result['tenant_addon']->refresh(), 'no longer needed');
        $this->assertSame('canceled', $result['tenant_addon']->refresh()->state);
        $this->assertSame(2, $this->quota->hardLimit($tenant, 'pos_devices'));
    }

    public function test_change_quantity_and_renew_on_active_addon(): void
    {
        $tenant = $this->subscribe('canteen');
        $addon = Addon::where('code', 'extra_pos')->firstOrFail();
        $result = $this->lifecycle->purchase($tenant, $addon, 1);
        $this->billing->settleManual($result['invoice'], 'bank', 'REF-5');
        $this->assertSame(3, $this->quota->hardLimit($tenant, 'pos_devices')); // 2 + 1

        $this->lifecycle->changeQuantity($tenant, $result['tenant_addon']->refresh(), 4);
        $this->assertSame(6, $this->quota->hardLimit($tenant, 'pos_devices')); // 2 + 4

        $ta = $result['tenant_addon']->refresh();
        $before = $ta->current_period_end;
        $renewed = $this->lifecycle->renew($tenant, $ta);
        $this->assertTrue($renewed->current_period_end->greaterThan($before));
    }

    public function test_purchase_requires_active_subscription(): void
    {
        $tenant = $this->makeTenant('nosub');
        $addon = Addon::where('code', 'extra_pos')->firstOrFail();

        $this->expectException(AddonException::class);
        $this->lifecycle->purchase($tenant, $addon, 1);
    }

    public function test_addon_capacity_is_tenant_isolated(): void
    {
        $alpha = $this->subscribe('alpha');
        $beta = $this->subscribe('beta');
        $addon = Addon::where('code', 'extra_pos')->firstOrFail();

        $result = $this->lifecycle->purchase($alpha, $addon, 3);
        $this->billing->settleManual($result['invoice'], 'bank', 'REF-A');

        // Alpha's add-on must never leak capacity into beta.
        $this->assertSame(5, $this->quota->hardLimit($alpha, 'pos_devices'));
        $this->assertSame(2, $this->quota->hardLimit($beta, 'pos_devices'));
    }
}
