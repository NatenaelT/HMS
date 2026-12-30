<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Commercial\Exceptions\FeatureNotEntitledException;
use App\Domain\Commercial\QuotaService;
use App\Domain\FixedAssets\Exceptions\FixedAssetException;
use App\Domain\FixedAssets\Models\FixedAsset;
use App\Domain\FixedAssets\Services\FixedAssetService;
use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\ProvisionsTenants;
use Tests\TestCase;

/**
 * Fixed Asset Management module (registry `fixed_assets`): straight-line
 * depreciation, disposal gain/loss, entitlement gate and cross-tenant isolation.
 */
class FixedAssetTest extends TestCase
{
    use ProvisionsTenants, RefreshDatabase;

    private function service(): FixedAssetService
    {
        return app(FixedAssetService::class);
    }

    public function test_straight_line_depreciation_and_net_book_value(): void
    {
        $tenant = $this->makeTenant('fa_a');

        $this->withinTenant($tenant, function () {
            // Cost 12,000.00, salvage 0, 24 months → 500.00/month.
            $asset = $this->service()->register([
                'name' => 'Commercial oven', 'category' => 'equipment',
                'acquired_on' => '2027-01-01', 'cost_minor' => 1200000,
                'salvage_minor' => 0, 'useful_life_months' => 24,
            ]);

            $this->assertSame(50000, $asset->monthlyDepreciationMinor());

            // After 6 months: 3,000.00 accumulated, NBV 9,000.00.
            $sixMonths = Carbon::parse('2027-07-01');
            $this->assertSame(300000, $asset->accumulatedDepreciationMinor($sixMonths));
            $this->assertSame(900000, $asset->netBookValueMinor($sixMonths));

            // Past the end of life it fully depreciates to salvage (0), not below.
            $afterLife = Carbon::parse('2030-01-01');
            $this->assertSame(1200000, $asset->accumulatedDepreciationMinor($afterLife));
            $this->assertSame(0, $asset->netBookValueMinor($afterLife));
        });
    }

    public function test_disposal_returns_gain_or_loss_against_net_book_value(): void
    {
        $tenant = $this->makeTenant('fa_b');

        $this->withinTenant($tenant, function () {
            $svc = $this->service();
            // 10,000.00 cost, 10 months, 1,000.00/month.
            $asset = $svc->register([
                'name' => 'Van', 'category' => 'vehicle',
                'acquired_on' => '2027-01-01', 'cost_minor' => 1000000,
                'salvage_minor' => 0, 'useful_life_months' => 10,
            ]);

            // After 4 months NBV = 6,000.00; sell for 6,500.00 → gain 500.00.
            $gain = $svc->dispose($asset, '2027-05-01', 650000);
            $this->assertSame(50000, $gain);
            $this->assertSame('disposed', $asset->fresh()->status);

            $this->expectException(FixedAssetException::class);
            $svc->dispose($asset->fresh(), '2027-06-01', 1000);
        });
    }

    public function test_assets_are_invisible_across_tenants(): void
    {
        $tenantA = $this->makeTenant('fa_owner');
        $id = null;
        $this->withinTenant($tenantA, function () use (&$id) {
            $id = $this->service()->register([
                'name' => 'Secret generator', 'acquired_on' => '2027-01-01',
                'cost_minor' => 500000, 'useful_life_months' => 12,
            ])->id;
        });

        $tenantB = $this->makeTenant('fa_rival');
        $this->withinTenant($tenantB, function () use ($id) {
            $this->assertNull(FixedAsset::query()->find($id));
            $this->assertSame(0, FixedAsset::query()->count());
        });

        $this->assertNotNull(FixedAsset::acrossTenants()->find($id));
    }

    public function test_console_entitlement_gate(): void
    {
        $this->seed(DatabaseSeeder::class);

        $owner = User::where('email', 'owner@addisgrand.test')->firstOrFail();
        $this->actingAs($owner)->get('http://addisgrand.betanor.et/fixed-assets')->assertOk()->assertSee('Fixed assets');

        $tenant = Tenant::where('slug', 'lalibelacafe')->firstOrFail();
        $this->assertFalse(app(QuotaService::class)->isFeatureEnabled($tenant, 'fixed_assets'));
        $this->expectException(FeatureNotEntitledException::class);
        app(QuotaService::class)->requireFeature($tenant, 'fixed_assets');
    }
}
