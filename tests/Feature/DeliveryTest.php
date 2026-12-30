<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Commercial\Exceptions\FeatureNotEntitledException;
use App\Domain\Commercial\QuotaService;
use App\Domain\Delivery\Exceptions\DeliveryException;
use App\Domain\Delivery\Models\DeliveryOrder;
use App\Domain\Delivery\Services\DeliveryService;
use App\Domain\Restaurant\Models\MenuCategory;
use App\Domain\Restaurant\Models\MenuItem;
use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ProvisionsTenants;
use Tests\TestCase;

/**
 * Food Delivery module (registry `food_delivery`): server-computed total with
 * menu snapshot, driver-before-dispatch guard, lifecycle, entitlement gate and
 * cross-tenant isolation.
 */
class DeliveryTest extends TestCase
{
    use ProvisionsTenants, RefreshDatabase;

    private function service(): DeliveryService
    {
        return app(DeliveryService::class);
    }

    private function menuItem(int $priceMinor): MenuItem
    {
        $cat = MenuCategory::create(['name' => 'Mains']);

        return MenuItem::create(['menu_category_id' => $cat->id, 'name' => 'Burger', 'base_price_minor' => $priceMinor]);
    }

    public function test_total_snapshot_and_dispatch_requires_driver(): void
    {
        $tenant = $this->makeTenant('dlv_a');

        $this->withinTenant($tenant, function () {
            $svc = $this->service();
            $burger = $this->menuItem(15000);

            $order = $svc->createOrder(
                ['customer_name' => 'Hanna', 'address' => 'Bole, Addis'],
                [['menu_item_id' => $burger->id, 'quantity' => 2], ['description' => 'Soda', 'quantity' => 1, 'unit_price_minor' => 2500]],
            );
            $this->assertSame(32500, $order->total_minor); // 2*150 + 25

            $svc->transition($order, 'preparing');

            // Can't go out for delivery without a driver.
            try {
                $svc->transition($order, 'out_for_delivery');
                $this->fail('Expected driver-required rejection.');
            } catch (DeliveryException) {
            }

            $svc->assignDriver($order, 'Dawit');
            $svc->transition($order->fresh(), 'out_for_delivery');
            $svc->transition($order->fresh(), 'delivered');
            $this->assertSame('delivered', $order->fresh()->status);
        });
    }

    public function test_delivered_order_is_immutable(): void
    {
        $tenant = $this->makeTenant('dlv_b');

        $this->withinTenant($tenant, function () {
            $svc = $this->service();
            $order = $svc->createOrder(['customer_name' => 'X', 'address' => 'Y'], [['description' => 'Z', 'quantity' => 1, 'unit_price_minor' => 1000]]);
            $svc->transition($order, 'preparing');
            $svc->assignDriver($order, 'D');
            $svc->transition($order->fresh(), 'out_for_delivery');
            $svc->transition($order->fresh(), 'delivered');

            $this->expectException(DeliveryException::class);
            $svc->addItem($order->fresh(), ['description' => 'Late', 'quantity' => 1, 'unit_price_minor' => 500]);
        });
    }

    public function test_orders_are_invisible_across_tenants(): void
    {
        $tenantA = $this->makeTenant('dlv_owner');
        $id = null;
        $this->withinTenant($tenantA, function () use (&$id) {
            $id = $this->service()->createOrder(['customer_name' => 'Secret', 'address' => 'Hidden'], [['description' => 'X', 'quantity' => 1, 'unit_price_minor' => 100]])->id;
        });

        $tenantB = $this->makeTenant('dlv_rival');
        $this->withinTenant($tenantB, function () use ($id) {
            $this->assertNull(DeliveryOrder::query()->find($id));
            $this->assertSame(0, DeliveryOrder::query()->count());
        });

        $this->assertNotNull(DeliveryOrder::acrossTenants()->find($id));
    }

    public function test_console_entitlement_gate(): void
    {
        $this->seed(DatabaseSeeder::class);

        $owner = User::where('email', 'owner@addisgrand.test')->firstOrFail();
        $this->actingAs($owner)->get('http://addisgrand.betanor.et/delivery')->assertOk()->assertSee('delivery');

        $tenant = Tenant::where('slug', 'lalibelacafe')->firstOrFail();
        $this->assertFalse(app(QuotaService::class)->isFeatureEnabled($tenant, 'food_delivery'));
        $this->expectException(FeatureNotEntitledException::class);
        app(QuotaService::class)->requireFeature($tenant, 'food_delivery');
    }
}
