<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Commercial\Exceptions\FeatureNotEntitledException;
use App\Domain\Commercial\QuotaService;
use App\Domain\Sustainability\Models\SustainabilityReading;
use App\Domain\Sustainability\Services\SustainabilityService;
use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ProvisionsTenants;
use Tests\TestCase;

/**
 * Sustainability module (registry `sustainability`): utility readings, per-utility
 * totals, entitlement gate and cross-tenant isolation.
 */
class SustainabilityReadingTest extends TestCase
{
    use ProvisionsTenants, RefreshDatabase;

    public function test_readings_total_by_utility_and_are_isolated(): void
    {
        $tenantA = $this->makeTenant('eco_a');
        $id = null;
        $this->withinTenant($tenantA, function () use (&$id) {
            $svc = app(SustainabilityService::class);
            $svc->recordReading(['utility' => 'electricity', 'value_units' => 1200, 'unit' => 'kwh', 'period_start' => '2026-11-01', 'period_end' => '2026-11-30']);
            $r = $svc->recordReading(['utility' => 'electricity', 'value_units' => 800, 'unit' => 'kwh', 'period_start' => '2026-12-01', 'period_end' => '2026-12-31']);
            $id = $r->id;

            $totals = $svc->totalsByUtility();
            $this->assertSame(2000, $totals['electricity']);
        });

        $tenantB = $this->makeTenant('eco_b');
        $this->withinTenant($tenantB, function () use ($id) {
            $this->assertNull(SustainabilityReading::query()->find($id));
            $this->assertSame(0, SustainabilityReading::query()->count());
            $this->assertSame([], app(SustainabilityService::class)->totalsByUtility());
        });

        $this->assertNotNull(SustainabilityReading::acrossTenants()->find($id));
    }

    public function test_console_entitlement_gate(): void
    {
        $this->seed(DatabaseSeeder::class);

        $owner = User::where('email', 'owner@addisgrand.test')->firstOrFail();
        $this->actingAs($owner)->get('http://addisgrand.betanor.et/sustainability')->assertOk()->assertSee('Sustainability');

        $tenant = Tenant::where('slug', 'lalibelacafe')->firstOrFail();
        $this->assertFalse(app(QuotaService::class)->isFeatureEnabled($tenant, 'sustainability'));
        $this->expectException(FeatureNotEntitledException::class);
        app(QuotaService::class)->requireFeature($tenant, 'sustainability');
    }
}
