<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Commercial\Exceptions\FeatureNotEntitledException;
use App\Domain\Commercial\QuotaService;
use App\Domain\Laundry\Exceptions\LaundryException;
use App\Domain\Laundry\Models\LaundryOrder;
use App\Domain\Laundry\Services\LaundryService;
use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ProvisionsTenants;
use Tests\TestCase;

/**
 * Laundry & valet module (registry `laundry`): order + line items, server-side
 * total, enforced lifecycle, entitlement gate and cross-tenant isolation.
 */
class LaundryOrderTest extends TestCase
{
    use ProvisionsTenants, RefreshDatabase;

    private function service(): LaundryService
    {
        return app(LaundryService::class);
    }

    public function test_order_total_is_computed_from_lines_and_follows_lifecycle(): void
    {
        $tenant = $this->makeTenant('laundry_a');

        $this->withinTenant($tenant, function () {
            $svc = $this->service();
            $order = $svc->createOrder(
                ['type' => 'guest', 'customer_name' => 'Room 204', 'express' => true],
                [
                    ['description' => 'Shirt', 'service' => 'press', 'quantity' => 3, 'unit_price_minor' => 2000],
                    ['description' => 'Suit', 'service' => 'dry_clean', 'quantity' => 1, 'unit_price_minor' => 12000],
                ],
            );

            $this->assertSame('LD-00001', $order->reference);
            $this->assertSame(3 * 2000 + 12000, $order->total_minor); // server-computed
            $this->assertSame('received', $order->status);

            $svc->transition($order, 'processing');
            $svc->transition($order, 'ready');
            $svc->transition($order, 'delivered');
            $order->refresh();

            $this->assertSame('delivered', $order->status);
            $this->assertNotNull($order->delivered_at);
        });
    }

    public function test_invalid_transition_and_mutating_terminal_order_are_rejected(): void
    {
        $tenant = $this->makeTenant('laundry_b');

        $this->withinTenant($tenant, function () {
            $svc = $this->service();
            $order = $svc->createOrder(['type' => 'house'], [['description' => 'Towels', 'quantity' => 10]]);

            // received -> delivered is not legal.
            try {
                $svc->transition($order, 'delivered');
                $this->fail('Expected LaundryException on illegal transition.');
            } catch (LaundryException) {
            }

            $svc->transition($order, 'cancelled');
            $this->expectException(LaundryException::class);
            $svc->addItem($order, ['description' => 'Extra', 'quantity' => 1]); // terminal => rejected
        });
    }

    public function test_orders_are_invisible_across_tenants(): void
    {
        $tenantA = $this->makeTenant('laundry_owner');
        $orderId = null;
        $this->withinTenant($tenantA, function () use (&$orderId) {
            $orderId = $this->service()->createOrder(['type' => 'guest'], [['description' => 'Secret', 'quantity' => 1]])->id;
        });

        $tenantB = $this->makeTenant('laundry_rival');
        $this->withinTenant($tenantB, function () use ($orderId) {
            $this->assertNull(LaundryOrder::query()->find($orderId));
            $this->assertSame(0, LaundryOrder::query()->count());
        });

        $this->assertNotNull(LaundryOrder::acrossTenants()->find($orderId));
    }

    public function test_entitled_tenant_can_open_console_and_unentitled_is_gated(): void
    {
        $this->seed(DatabaseSeeder::class);

        $owner = User::where('email', 'owner@addisgrand.test')->firstOrFail();
        $this->actingAs($owner)->get('http://addisgrand.betanor.et/laundry')->assertOk()->assertSee('Laundry');

        // restaurant_lite tenant is not entitled to laundry.
        $tenant = Tenant::where('slug', 'lalibelacafe')->firstOrFail();
        $this->assertFalse(app(QuotaService::class)->isFeatureEnabled($tenant, 'laundry'));
        $this->expectException(FeatureNotEntitledException::class);
        app(QuotaService::class)->requireFeature($tenant, 'laundry');
    }
}
