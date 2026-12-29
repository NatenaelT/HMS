<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Commercial\Models\Plan;
use App\Domain\Commercial\Models\Subscription;
use App\Domain\Restaurant\Models\MenuCategory;
use App\Domain\Restaurant\Models\MenuItem;
use App\Domain\Restaurant\Models\Modifier;
use App\Domain\Restaurant\Models\Order;
use App\Domain\Restaurant\Models\Payment;
use App\Domain\Restaurant\Models\Receipt;
use App\Domain\Restaurant\Services\KitchenService;
use App\Domain\Restaurant\Services\OrderService;
use App\Domain\Restaurant\Services\PaymentService;
use App\Domain\Restaurant\Services\ShiftService;
use App\Domain\Tenancy\Models\Outlet;
use App\Domain\Tenancy\Models\Tenant;
use Database\Seeders\CommercialCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ProvisionsTenants;
use Tests\TestCase;

/**
 * AT-05 — dine-in order → KDS → split tender → refund → shift close.
 * AT-06 — a duplicate payment callback never double-charges.
 * Money math is deterministic in integer minor units.
 */
class RestaurantOrderToCashTest extends TestCase
{
    use ProvisionsTenants, RefreshDatabase;

    private OrderService $orders;

    private KitchenService $kitchen;

    private PaymentService $payments;

    private ShiftService $shifts;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CommercialCatalogSeeder::class);
        $this->orders = app(OrderService::class);
        $this->kitchen = app(KitchenService::class);
        $this->payments = app(PaymentService::class);
        $this->shifts = app(ShiftService::class);
    }

    /** @return array{0:Tenant,1:Outlet,2:MenuItem,3:Modifier} */
    private function makeRestaurant(string $slug, string $planKey = 'restaurant_pro'): array
    {
        $tenant = $this->makeTenant($slug);
        $version = Plan::where('key', $planKey)->first()->versions()->where('version', 1)->first();

        return $this->withinTenant($tenant, function () use ($tenant, $version) {
            Subscription::create(['plan_version_id' => $version->id, 'state' => 'active', 'current_period_end' => now()->addMonth()]);

            $outlet = Outlet::create(['tenant_id' => $tenant->id, 'name' => 'Main', 'type' => 'restaurant']);
            $cat = MenuCategory::create(['tenant_id' => $tenant->id, 'outlet_id' => $outlet->id, 'name' => 'Mains']);
            $item = MenuItem::create(['tenant_id' => $tenant->id, 'menu_category_id' => $cat->id, 'name' => 'Doro Wot', 'base_price_minor' => 20000]);
            $mod = Modifier::create(['tenant_id' => $tenant->id, 'name' => 'Extra egg', 'price_delta_minor' => 5000]);

            return [$tenant, $outlet, $item, $mod];
        });
    }

    public function test_full_dine_in_order_to_cash_flow(): void
    {
        [$tenant, $outlet, $item, $mod] = $this->makeRestaurant('cafe_a');

        $this->withinTenant($tenant, function () use ($tenant, $outlet, $item, $mod) {
            $shift = $this->shifts->open($outlet->id, 100000);
            $order = $this->orders->open($tenant, $outlet->id, 'dine_in', null, $shift->id, 2);

            // 2 × (200.00 + 50.00 modifier) = 500.00
            $this->orders->addItem($order, $item, 2, null, [$mod->id]);
            $order->refresh();
            $this->assertSame(50000, $order->subtotal_minor);

            // 15% exclusive VAT on 500.00 = 75.00 → total 575.00
            $this->assertSame(7500, $order->tax_minor);
            $this->assertSame(57500, $order->total_minor);

            // Send to kitchen → exactly one ticket with the line.
            $ticket = $this->kitchen->sendToKitchen($order);
            $this->assertSame(1, $order->tickets()->count());
            $this->assertSame(1, $ticket->lines()->count());

            // KDS flow forward only.
            $this->kitchen->advance($ticket, 'accepted');
            $this->kitchen->advance($ticket, 'preparing');
            $this->kitchen->advance($ticket, 'ready');
            $this->assertNotNull($ticket->refresh()->ready_at);

            // Split tender: 300.00 cash + 275.00 card = 575.00.
            $this->payments->capture($order, 'cash', 30000, 'pay-cash-1', $shift->id);
            $order->refresh();
            $this->assertFalse($order->isPaid());

            $this->payments->capture($order, 'card_ref', 27500, 'pay-card-1', $shift->id);
            $order->refresh();
            $this->assertTrue($order->isPaid());
            $this->assertSame(57500, $order->paid_minor);

            // Receipt issued on settlement.
            $this->assertSame(1, Receipt::where('order_id', $order->id)->whereNull('copy_of')->count());

            // Refund part of the cash tender.
            $refund = $this->payments->refund($order, 10000, 'Comped starter');
            $this->assertSame(10000, $refund->amount_minor);

            // Close shift: expected = float 1000 + cash 300 = 1300.00; counted 1300 → variance 0.
            $closed = $this->shifts->close($shift, 130000);
            $this->assertSame(130000, $closed->expected_cash_minor);
            $this->assertSame(0, $closed->variance_minor);
        });
    }

    public function test_duplicate_payment_callback_does_not_double_charge(): void
    {
        [$tenant, $outlet, $item] = $this->makeRestaurant('cafe_b');

        $this->withinTenant($tenant, function () use ($tenant, $outlet, $item) {
            $order = $this->orders->open($tenant, $outlet->id, 'counter');
            $this->orders->addItem($order, $item, 1); // 200.00 + 15% = 230.00

            $order->refresh();
            $this->assertSame(23000, $order->total_minor);

            $p1 = $this->payments->capture($order, 'mobile', 23000, 'callback-xyz');
            $p2 = $this->payments->capture($order, 'mobile', 23000, 'callback-xyz'); // replay

            $this->assertSame($p1->id, $p2->id);
            $this->assertSame(1, Payment::where('order_id', $order->id)->count());

            $order->refresh();
            $this->assertSame(23000, $order->paid_minor);
            $this->assertTrue($order->isPaid());
        });
    }

    public function test_paid_order_cannot_be_modified(): void
    {
        [$tenant, $outlet, $item] = $this->makeRestaurant('cafe_c');

        $this->withinTenant($tenant, function () use ($tenant, $outlet, $item) {
            $order = $this->orders->open($tenant, $outlet->id, 'counter');
            $this->orders->addItem($order, $item, 1);
            $order->refresh();
            $this->payments->capture($order, 'cash', $order->total_minor, 'k1');

            $this->expectException(\RuntimeException::class);
            $this->orders->addItem($order->refresh(), $item, 1);
        });
    }
}
