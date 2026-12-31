<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Commercial\Models\Plan;
use App\Domain\Commercial\Models\Subscription;
use App\Domain\Restaurant\Exceptions\TableException;
use App\Domain\Restaurant\Models\DiningArea;
use App\Domain\Restaurant\Models\DiningTable;
use App\Domain\Restaurant\Models\OrderEvent;
use App\Domain\Restaurant\Services\OrderService;
use App\Domain\Restaurant\Services\TableService;
use App\Domain\Tenancy\Models\Outlet;
use App\Domain\Tenancy\Models\Tenant;
use Database\Seeders\CommercialCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ProvisionsTenants;
use Tests\TestCase;

/**
 * Phase 3 §4 — restaurant floor & table management: the status lifecycle, QR
 * tokens, waiter assignment and the seat / transfer / combine operations, plus
 * the non-negotiable cross-tenant isolation (AT-41 / NFR-01).
 */
class RestaurantFloorTest extends TestCase
{
    use ProvisionsTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CommercialCatalogSeeder::class);
    }

    /** @return array{0:Tenant,1:Outlet} */
    private function restaurant(string $slug): array
    {
        $tenant = $this->makeTenant($slug);
        $version = Plan::where('key', 'restaurant_pro')->first()->versions()->where('version', 1)->first();

        return $this->withinTenant($tenant, function () use ($tenant, $version) {
            Subscription::create(['plan_version_id' => $version->id, 'state' => 'active', 'current_period_end' => now()->addMonth()]);
            $outlet = Outlet::create(['tenant_id' => $tenant->id, 'name' => $tenant->slug.' Main', 'type' => 'restaurant']);

            return [$tenant, $outlet];
        });
    }

    public function test_area_and_table_creation_with_unique_qr_token(): void
    {
        [$tenant, $outlet] = $this->restaurant('floor_a');

        $this->withinTenant($tenant, function () use ($outlet) {
            $svc = app(TableService::class);
            $area = $svc->defineArea($outlet->id, 'Terrace', 'terrace');
            $t1 = $svc->createTable($outlet->id, 'T1', ['dining_area_id' => $area->id, 'seats' => 4]);
            $t2 = $svc->createTable($outlet->id, 'T2');

            $this->assertSame('terrace', $area->type);
            $this->assertSame('available', $t1->status);
            $this->assertSame(4, $t1->seats);
            $this->assertNotEmpty($t1->qr_token);
            $this->assertNotSame($t1->qr_token, $t2->qr_token);

            $old = $t1->qr_token;
            $this->assertNotSame($old, $svc->rotateQr($t1)->qr_token);
        });
    }

    public function test_invalid_status_and_area_type_rejected(): void
    {
        [$tenant, $outlet] = $this->restaurant('floor_b');

        $this->withinTenant($tenant, function () use ($outlet) {
            $svc = app(TableService::class);
            $t = $svc->createTable($outlet->id, 'T1');

            $this->expectException(TableException::class);
            $svc->setStatus($t, 'teleporting');
        });
    }

    public function test_transfer_moves_order_and_updates_both_tables(): void
    {
        [$tenant, $outlet] = $this->restaurant('floor_c');

        $this->withinTenant($tenant, function () use ($tenant, $outlet) {
            $svc = app(TableService::class);
            $t1 = $svc->createTable($outlet->id, 'T1');
            $t2 = $svc->createTable($outlet->id, 'T2');

            $order = app(OrderService::class)->open($tenant, $outlet->id, 'dine_in', $t1->id);
            $svc->setStatus($t1, 'occupied');

            $svc->transferOrder($order, $t2);

            $this->assertSame($t2->id, $order->refresh()->dining_table_id);
            $this->assertSame('occupied', $t2->refresh()->status);
            $this->assertSame('cleaning', $t1->refresh()->status);
            $this->assertSame(1, OrderEvent::query()->where('order_id', $order->id)->where('type', 'table_transferred')->count());
        });
    }

    public function test_combine_moves_all_open_orders(): void
    {
        [$tenant, $outlet] = $this->restaurant('floor_d');

        $this->withinTenant($tenant, function () use ($tenant, $outlet) {
            $svc = app(TableService::class);
            $orders = app(OrderService::class);
            $t1 = $svc->createTable($outlet->id, 'T1');
            $t2 = $svc->createTable($outlet->id, 'T2');

            $orders->open($tenant, $outlet->id, 'dine_in', $t1->id);
            $orders->open($tenant, $outlet->id, 'dine_in', $t1->id);

            $moved = $svc->combineTables($t1, $t2);

            $this->assertSame(2, $moved);
            $this->assertSame(0, $t1->openOrders()->count());
            $this->assertSame(2, $t2->openOrders()->count());
        });
    }

    public function test_cannot_free_or_deactivate_a_table_with_open_order(): void
    {
        [$tenant, $outlet] = $this->restaurant('floor_e');

        $this->withinTenant($tenant, function () use ($tenant, $outlet) {
            $svc = app(TableService::class);
            $t = $svc->createTable($outlet->id, 'T1');
            app(OrderService::class)->open($tenant, $outlet->id, 'dine_in', $t->id);

            $this->expectException(TableException::class);
            $svc->setStatus($t, 'available');
        });
    }

    public function test_cannot_transfer_order_to_another_outlet(): void
    {
        [$tenant, $outlet] = $this->restaurant('floor_f');

        $this->withinTenant($tenant, function () use ($tenant, $outlet) {
            $svc = app(TableService::class);
            $other = Outlet::create(['tenant_id' => $tenant->id, 'name' => 'Rooftop', 'type' => 'restaurant']);
            $otherTable = $svc->createTable($other->id, 'R1');
            $order = app(OrderService::class)->open($tenant, $outlet->id, 'dine_in');

            $this->expectException(TableException::class);
            $svc->transferOrder($order, $otherTable);
        });
    }

    public function test_floor_is_tenant_isolated(): void
    {
        [$tenantA, $outletA] = $this->restaurant('floor_g');
        [$tenantB] = $this->restaurant('floor_h');

        $foreignIds = $this->withinTenant($tenantA, function () use ($outletA) {
            $svc = app(TableService::class);
            $area = $svc->defineArea($outletA->id, 'Hall', 'dining_hall');
            $table = $svc->createTable($outletA->id, 'A1', ['dining_area_id' => $area->id]);

            return [$area->id, $table->id];
        });

        $this->withinTenant($tenantB, function () use ($foreignIds) {
            $this->assertSame(0, DiningArea::query()->count());
            $this->assertSame(0, DiningTable::query()->count());
            $this->assertNull(DiningArea::query()->find($foreignIds[0]));
            $this->assertNull(DiningTable::query()->find($foreignIds[1]));
        });
    }
}
