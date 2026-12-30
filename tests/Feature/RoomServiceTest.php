<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Commercial\Exceptions\FeatureNotEntitledException;
use App\Domain\Commercial\QuotaService;
use App\Domain\Restaurant\Models\MenuCategory;
use App\Domain\Restaurant\Models\MenuItem;
use App\Domain\RoomService\Exceptions\RoomServiceException;
use App\Domain\RoomService\Models\RoomServiceOrder;
use App\Domain\RoomService\Services\RoomServiceOrderService;
use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ProvisionsTenants;
use Tests\TestCase;

/**
 * Room Service module (registry `room_service`): server-computed totals with
 * menu-price snapshot, lifecycle guard, entitlement gate and cross-tenant
 * isolation.
 */
class RoomServiceTest extends TestCase
{
    use ProvisionsTenants, RefreshDatabase;

    private function service(): RoomServiceOrderService
    {
        return app(RoomServiceOrderService::class);
    }

    private function menuItem(int $priceMinor): MenuItem
    {
        $cat = MenuCategory::create(['name' => 'Mains']);

        return MenuItem::create(['menu_category_id' => $cat->id, 'name' => 'Club sandwich', 'base_price_minor' => $priceMinor]);
    }

    public function test_total_is_server_computed_and_snapshots_menu_price(): void
    {
        $tenant = $this->makeTenant('rs_a');

        $this->withinTenant($tenant, function () {
            $item = $this->menuItem(18000); // 180.00

            $order = $this->service()->createOrder(
                ['room_number' => '101', 'guest_name' => 'Abebe'],
                [
                    ['menu_item_id' => $item->id, 'quantity' => 2],        // snapshot 180.00 x2
                    ['description' => 'Still water', 'quantity' => 1, 'unit_price_minor' => 3000],
                ],
            );

            $this->assertSame(39000, $order->total_minor); // 2*180 + 30 = 390.00

            // Changing the menu price later must NOT change the snapshotted line.
            $item->update(['base_price_minor' => 25000]);
            $this->assertSame(36000, (int) $order->items()->whereNotNull('menu_item_id')->value('line_total_minor'));
        });
    }

    public function test_delivered_order_cannot_be_changed(): void
    {
        $tenant = $this->makeTenant('rs_b');

        $this->withinTenant($tenant, function () {
            $svc = $this->service();
            $order = $svc->createOrder(['room_number' => '202'], [['description' => 'Tea', 'quantity' => 1, 'unit_price_minor' => 2000]]);
            $svc->transition($order, 'preparing');
            $svc->transition($order, 'delivered');

            $this->expectException(RoomServiceException::class);
            $svc->addItem($order, ['description' => 'Extra', 'quantity' => 1, 'unit_price_minor' => 1000]);
        });
    }

    public function test_orders_are_invisible_across_tenants(): void
    {
        $tenantA = $this->makeTenant('rs_owner');
        $id = null;
        $this->withinTenant($tenantA, function () use (&$id) {
            $id = $this->service()->createOrder(['room_number' => '303'], [['description' => 'X', 'quantity' => 1, 'unit_price_minor' => 100]])->id;
        });

        $tenantB = $this->makeTenant('rs_rival');
        $this->withinTenant($tenantB, function () use ($id) {
            $this->assertNull(RoomServiceOrder::query()->find($id));
            $this->assertSame(0, RoomServiceOrder::query()->count());
        });

        $this->assertNotNull(RoomServiceOrder::acrossTenants()->find($id));
    }

    public function test_console_entitlement_gate(): void
    {
        $this->seed(DatabaseSeeder::class);

        $owner = User::where('email', 'owner@addisgrand.test')->firstOrFail();
        $this->actingAs($owner)->get('http://addisgrand.betanor.et/room-service')->assertOk()->assertSee('Room service');

        $tenant = Tenant::where('slug', 'lalibelacafe')->firstOrFail();
        $this->assertFalse(app(QuotaService::class)->isFeatureEnabled($tenant, 'room_service'));
        $this->expectException(FeatureNotEntitledException::class);
        app(QuotaService::class)->requireFeature($tenant, 'room_service');
    }
}
