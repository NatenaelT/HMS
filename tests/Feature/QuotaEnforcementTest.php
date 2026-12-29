<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Commercial\Exceptions\FeatureNotEntitledException;
use App\Domain\Commercial\Exceptions\QuotaExceededException;
use App\Domain\Commercial\Models\CapacityMeter;
use App\Domain\Commercial\Models\Plan;
use App\Domain\Commercial\Models\Subscription;
use App\Domain\Commercial\Models\SubscriptionLimitOverride;
use App\Domain\Commercial\QuotaService;
use App\Domain\Tenancy\Models\Tenant;
use Database\Seeders\CommercialCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ProvisionsTenants;
use Tests\TestCase;

/**
 * AT-02 / AT-17 — feature flags and capacity limits are enforced on the server;
 * upgrade (override) restores access without deploy; metering is idempotent.
 */
class QuotaEnforcementTest extends TestCase
{
    use ProvisionsTenants, RefreshDatabase;

    private QuotaService $quota;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CommercialCatalogSeeder::class);
        $this->quota = app(QuotaService::class);
    }

    private function subscribe(string $slug, string $planKey): Tenant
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

    public function test_feature_not_in_plan_is_denied(): void
    {
        $tenant = $this->subscribe('cafe', 'restaurant_lite');

        $this->assertTrue($this->quota->isFeatureEnabled($tenant, 'pos'));
        $this->assertFalse($this->quota->isFeatureEnabled($tenant, 'kds'));

        $this->expectException(FeatureNotEntitledException::class);
        $this->quota->requireFeature($tenant, 'kds');
    }

    public function test_hard_limit_blocks_then_override_allows(): void
    {
        $tenant = $this->subscribe('cafe', 'restaurant_lite'); // pos_devices hard = 2

        $this->quota->recordEvent($tenant, 'pos_devices', 'device-1');
        $this->quota->recordEvent($tenant, 'pos_devices', 'device-2');

        $this->assertSame('hard_blocked', $this->quota->check($tenant, 'pos_devices', 1)['status']);

        $threw = false;
        try {
            $this->quota->enforce($tenant, 'pos_devices', 1);
        } catch (QuotaExceededException) {
            $threw = true;
        }
        $this->assertTrue($threw, 'Expected QuotaExceededException at the hard limit.');

        // Negotiated upgrade (override) raises the limit — no deploy.
        $subscription = Subscription::acrossTenants()->where('tenant_id', $tenant->id)->first();
        SubscriptionLimitOverride::create([
            'subscription_id' => $subscription->id,
            'capacity_meter_id' => CapacityMeter::where('key', 'pos_devices')->first()->id,
            'hard_limit' => 5,
            'effective_at' => now(),
            'reason' => 'customer upgrade',
        ]);

        $this->assertSame('allowed', $this->quota->check($tenant, 'pos_devices', 1)['status']);
    }

    public function test_metering_is_idempotent_on_replay(): void
    {
        $tenant = $this->subscribe('cafe', 'restaurant_lite');

        $this->quota->recordEvent($tenant, 'transactions', 'order-777');
        $this->quota->recordEvent($tenant, 'transactions', 'order-777'); // replay

        $this->assertSame(1, $this->quota->currentUsage($tenant, 'transactions'));
    }
}
