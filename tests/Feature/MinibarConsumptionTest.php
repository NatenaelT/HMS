<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Commercial\Exceptions\FeatureNotEntitledException;
use App\Domain\Commercial\QuotaService;
use App\Domain\Minibar\Exceptions\MinibarException;
use App\Domain\Minibar\Models\MinibarConsumption;
use App\Domain\Minibar\Models\MinibarItem;
use App\Domain\Minibar\Services\MinibarService;
use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ProvisionsTenants;
use Tests\TestCase;

/**
 * Minibar module (registry `minibar`): catalogue + consumption posting with a
 * server-snapshotted price, charge/void guard, entitlement gate and isolation.
 */
class MinibarConsumptionTest extends TestCase
{
    use ProvisionsTenants, RefreshDatabase;

    private function service(): MinibarService
    {
        return app(MinibarService::class);
    }

    public function test_consumption_snapshots_catalogue_price_and_can_be_charged(): void
    {
        $tenant = $this->makeTenant('minibar_a');

        $this->withinTenant($tenant, function () {
            $svc = $this->service();
            $item = $svc->createItem(['name' => 'Water', 'price_minor' => 3000, 'category' => 'beverage']);

            $c = $svc->postConsumption($item, 'Room 101', 2);
            $this->assertSame(3000, $c->unit_price_minor);
            $this->assertSame(6000, $c->total_minor); // server-computed from catalogue price
            $this->assertSame('pending', $c->status);

            $svc->markCharged($c);
            $this->assertSame('charged', $c->refresh()->status);

            // A charged consumption cannot be charged or voided again.
            $this->expectException(MinibarException::class);
            $svc->void($c);
        });
    }

    public function test_consumption_is_invisible_across_tenants(): void
    {
        $tenantA = $this->makeTenant('minibar_owner');
        $cid = null;
        $this->withinTenant($tenantA, function () use (&$cid) {
            $item = $this->service()->createItem(['name' => 'Cola', 'price_minor' => 2500]);
            $cid = $this->service()->postConsumption($item, 'Room 9', 1)->id;
        });

        $tenantB = $this->makeTenant('minibar_rival');
        $this->withinTenant($tenantB, function () use ($cid) {
            $this->assertNull(MinibarConsumption::query()->find($cid));
            $this->assertSame(0, MinibarItem::query()->count());
        });

        $this->assertNotNull(MinibarConsumption::acrossTenants()->find($cid));
    }

    public function test_console_entitlement_gate(): void
    {
        $this->seed(DatabaseSeeder::class);

        $owner = User::where('email', 'owner@addisgrand.test')->firstOrFail();
        $this->actingAs($owner)->get('http://addisgrand.betanor.et/minibar')->assertOk()->assertSee('Minibar');

        $tenant = Tenant::where('slug', 'lalibelacafe')->firstOrFail();
        $this->assertFalse(app(QuotaService::class)->isFeatureEnabled($tenant, 'minibar'));
        $this->expectException(FeatureNotEntitledException::class);
        app(QuotaService::class)->requireFeature($tenant, 'minibar');
    }
}
