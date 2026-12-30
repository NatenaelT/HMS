<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Bar\Exceptions\BarException;
use App\Domain\Bar\Models\BarTab;
use App\Domain\Bar\Services\BarService;
use App\Domain\Commercial\Exceptions\FeatureNotEntitledException;
use App\Domain\Commercial\QuotaService;
use App\Domain\Restaurant\Models\MenuCategory;
use App\Domain\Restaurant\Models\MenuItem;
use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ProvisionsTenants;
use Tests\TestCase;

/**
 * Bar Management module (registry `bar_management`): server-computed tab totals
 * with menu-price snapshot, settle/void lifecycle, entitlement gate and
 * cross-tenant isolation.
 */
class BarTest extends TestCase
{
    use ProvisionsTenants, RefreshDatabase;

    private function service(): BarService
    {
        return app(BarService::class);
    }

    private function menuItem(int $priceMinor): MenuItem
    {
        $cat = MenuCategory::create(['name' => 'Drinks']);

        return MenuItem::create(['menu_category_id' => $cat->id, 'name' => 'Draft beer', 'base_price_minor' => $priceMinor]);
    }

    public function test_tab_total_is_server_computed_from_snapshotted_lines(): void
    {
        $tenant = $this->makeTenant('bar_a');

        $this->withinTenant($tenant, function () {
            $svc = $this->service();
            $beer = $this->menuItem(8000); // 80.00

            $tab = $svc->openTab(['name' => 'Table 5']);
            $svc->addItem($tab, ['menu_item_id' => $beer->id, 'quantity' => 3]); // 240.00
            $svc->addItem($tab, ['description' => 'Service', 'quantity' => 1, 'unit_price_minor' => 1000]);

            $this->assertSame(25000, $tab->fresh()->total_minor); // 240 + 10

            $svc->settle($tab);
            $this->assertSame('settled', $tab->fresh()->status);

            // No further items on a settled tab.
            $this->expectException(BarException::class);
            $svc->addItem($tab->fresh(), ['description' => 'Late drink', 'quantity' => 1, 'unit_price_minor' => 5000]);
        });
    }

    public function test_voided_tab_cannot_be_settled(): void
    {
        $tenant = $this->makeTenant('bar_b');

        $this->withinTenant($tenant, function () {
            $svc = $this->service();
            $tab = $svc->openTab(['name' => 'Walk-in']);
            $svc->void($tab);
            $this->assertSame('void', $tab->fresh()->status);

            $this->expectException(BarException::class);
            $svc->settle($tab->fresh());
        });
    }

    public function test_tabs_are_invisible_across_tenants(): void
    {
        $tenantA = $this->makeTenant('bar_owner');
        $id = null;
        $this->withinTenant($tenantA, function () use (&$id) {
            $id = $this->service()->openTab(['name' => 'Secret'])->id;
        });

        $tenantB = $this->makeTenant('bar_rival');
        $this->withinTenant($tenantB, function () use ($id) {
            $this->assertNull(BarTab::query()->find($id));
            $this->assertSame(0, BarTab::query()->count());
        });

        $this->assertNotNull(BarTab::acrossTenants()->find($id));
    }

    public function test_console_entitlement_gate(): void
    {
        $this->seed(DatabaseSeeder::class);

        $owner = User::where('email', 'owner@addisgrand.test')->firstOrFail();
        $this->actingAs($owner)->get('http://addisgrand.betanor.et/bar')->assertOk()->assertSee('Bar management');

        $tenant = Tenant::where('slug', 'lalibelacafe')->firstOrFail();
        $this->assertFalse(app(QuotaService::class)->isFeatureEnabled($tenant, 'bar_management'));
        $this->expectException(FeatureNotEntitledException::class);
        app(QuotaService::class)->requireFeature($tenant, 'bar_management');
    }
}
