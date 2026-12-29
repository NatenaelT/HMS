<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Commercial\Models\Plan;
use App\Domain\Commercial\Models\Subscription;
use App\Domain\Restaurant\Models\MenuCategory;
use App\Domain\Restaurant\Models\MenuItem;
use App\Domain\Restaurant\Models\Order;
use App\Domain\Restaurant\Services\OrderService;
use App\Domain\Tenancy\Models\Outlet;
use App\Domain\Tenancy\Models\Tenant;
use Database\Seeders\CommercialCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ProvisionsTenants;
use Tests\TestCase;

/**
 * AT-01 / NFR-01 — the restaurant tables are tenant-isolated: one tenant's POS
 * never sees another tenant's menu or orders, and the fail-closed scope hides
 * them even when queried directly.
 */
class RestaurantIsolationTest extends TestCase
{
    use ProvisionsTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CommercialCatalogSeeder::class);
    }

    private function restaurant(string $slug): array
    {
        $tenant = $this->makeTenant($slug);
        $version = Plan::where('key', 'restaurant_pro')->first()->versions()->where('version', 1)->first();

        return $this->withinTenant($tenant, function () use ($tenant, $version) {
            Subscription::create(['plan_version_id' => $version->id, 'state' => 'active', 'current_period_end' => now()->addMonth()]);
            $outlet = Outlet::create(['tenant_id' => $tenant->id, 'name' => $tenant->slug.' Main', 'type' => 'restaurant']);
            $cat = MenuCategory::create(['tenant_id' => $tenant->id, 'outlet_id' => $outlet->id, 'name' => 'Mains']);
            $item = MenuItem::create(['tenant_id' => $tenant->id, 'menu_category_id' => $cat->id, 'name' => $tenant->slug.' dish', 'base_price_minor' => 10000]);
            app(OrderService::class)->open($tenant, $outlet->id, 'counter');

            return [$tenant, $item];
        });
    }

    public function test_orders_and_menu_are_scoped_to_their_tenant(): void
    {
        [$tenantA] = $this->restaurant('rest_a');
        [$tenantB] = $this->restaurant('rest_b');

        $this->withinTenant($tenantA, function () {
            $this->assertSame(1, Order::query()->count());
            $this->assertSame(1, MenuItem::query()->count());
            $this->assertStringContainsString('rest_a', MenuItem::query()->first()->name);
        });

        $this->withinTenant($tenantB, function () {
            $this->assertSame(1, Order::query()->count());
            $this->assertStringContainsString('rest_b', MenuItem::query()->first()->name);
        });
    }

    public function test_tenant_cannot_load_another_tenants_order_by_id(): void
    {
        [$tenantA] = $this->restaurant('rest_c');
        [$tenantB] = $this->restaurant('rest_d');

        $foreignId = $this->withinTenant($tenantA, fn () => Order::query()->first()->id);

        $this->withinTenant($tenantB, function () use ($foreignId) {
            $this->assertNull(Order::query()->find($foreignId));
        });
    }
}
