<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Commercial\Models\Plan;
use App\Domain\Commercial\Models\Subscription;
use App\Domain\Delivery\Models\DeliveryRider;
use App\Domain\Delivery\Models\DeliveryZone;
use App\Domain\Delivery\Services\DeliveryService;
use App\Domain\Tenancy\Models\Tenant;
use Database\Seeders\CommercialCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\Concerns\ProvisionsTenants;
use Tests\TestCase;

/**
 * Phase 3 §33/§36 — delivery zones with server-side fees, minimum-order
 * enforcement, managed riders, rider assignment and tenant isolation.
 */
class DeliveryDepthTest extends TestCase
{
    use ProvisionsTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CommercialCatalogSeeder::class);
    }

    private function tenant(string $slug): Tenant
    {
        $tenant = $this->makeTenant($slug);
        $version = Plan::where('key', 'restaurant_pro')->first()->versions()->where('version', 1)->first();
        $this->withinTenant($tenant, fn () => Subscription::create([
            'plan_version_id' => $version->id, 'state' => 'active', 'current_period_end' => now()->addMonth(),
        ]));

        return $tenant;
    }

    public function test_zone_fee_is_computed_server_side_with_free_threshold(): void
    {
        $tenant = $this->tenant('dz_a');

        $this->withinTenant($tenant, function () {
            $svc = app(DeliveryService::class);
            $zone = $svc->defineZone(['name' => 'Bole', 'flat_fee_minor' => 2500, 'min_order_minor' => 5000, 'free_threshold_minor' => 30000]);

            // Below threshold → flat fee added to subtotal.
            $order = $svc->createOrder(['customer_name' => 'A', 'address' => 'Bole'], [['description' => 'Pizza', 'quantity' => 1, 'unit_price_minor' => 20000]]);
            $svc->applyZone($order, $zone);
            $order->refresh();
            $this->assertSame(20000, $order->subtotal_minor);
            $this->assertSame(2500, $order->delivery_fee_minor);
            $this->assertSame(22500, $order->total_minor);

            // At/above threshold → free delivery.
            $order2 = $svc->createOrder(['customer_name' => 'B', 'address' => 'Bole'], [['description' => 'Feast', 'quantity' => 1, 'unit_price_minor' => 30000]]);
            $svc->applyZone($order2, $zone);
            $this->assertSame(0, $order2->refresh()->delivery_fee_minor);
            $this->assertSame(30000, $order2->total_minor);
        });
    }

    public function test_order_below_zone_minimum_is_rejected(): void
    {
        $tenant = $this->tenant('dz_b');

        $this->withinTenant($tenant, function () {
            $svc = app(DeliveryService::class);
            $zone = $svc->defineZone(['name' => 'Far', 'flat_fee_minor' => 4000, 'min_order_minor' => 15000]);
            $order = $svc->createOrder(['customer_name' => 'C', 'address' => 'Far'], [['description' => 'Snack', 'quantity' => 1, 'unit_price_minor' => 5000]]);

            $this->expectException(RuntimeException::class);
            $svc->applyZone($order, $zone);
        });
    }

    public function test_rider_assignment_requires_assignable_rider(): void
    {
        $tenant = $this->tenant('dz_c');

        $this->withinTenant($tenant, function () use ($tenant) {
            $svc = app(DeliveryService::class);
            $order = $svc->createOrder(['customer_name' => 'D', 'address' => 'Z'], [['description' => 'X', 'quantity' => 1, 'unit_price_minor' => 1000]]);

            $suspended = $svc->registerRider($tenant, ['name' => 'Sam', 'status' => 'suspended']);
            try {
                $svc->assignRider($order, $suspended);
                $this->fail('Expected a suspended rider to be rejected.');
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('not available', $e->getMessage());
            }

            $rider = $svc->registerRider($tenant, ['name' => 'Abel', 'vehicle_type' => 'motorbike']);
            $svc->assignRider($order, $rider);
            $this->assertSame($rider->id, $order->refresh()->delivery_rider_id);
            $this->assertSame('Abel', $order->refresh()->driver_name); // dispatch guard stays satisfied
        });
    }

    public function test_zones_and_riders_are_tenant_isolated(): void
    {
        $tenantA = $this->tenant('dz_d');
        $tenantB = $this->tenant('dz_e');

        $ids = $this->withinTenant($tenantA, function () use ($tenantA) {
            $svc = app(DeliveryService::class);

            return [
                'zone' => $svc->defineZone(['name' => 'A-zone'])->id,
                'rider' => $svc->registerRider($tenantA, ['name' => 'A-rider'])->id,
            ];
        });

        $this->withinTenant($tenantB, function () use ($ids) {
            $this->assertSame(0, DeliveryZone::query()->count());
            $this->assertSame(0, DeliveryRider::query()->count());
            $this->assertNull(DeliveryZone::query()->find($ids['zone']));
            $this->assertNull(DeliveryRider::query()->find($ids['rider']));
        });
    }
}
