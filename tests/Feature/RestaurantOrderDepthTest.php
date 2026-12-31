<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Commercial\Models\Plan;
use App\Domain\Commercial\Models\Subscription;
use App\Domain\Restaurant\Models\KitchenTicket;
use App\Domain\Restaurant\Models\MenuCategory;
use App\Domain\Restaurant\Models\MenuItem;
use App\Domain\Restaurant\Services\KitchenService;
use App\Domain\Restaurant\Services\OrderService;
use App\Domain\Tenancy\Models\Outlet;
use App\Domain\Tenancy\Models\Tenant;
use Database\Seeders\CommercialCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\Concerns\ProvisionsTenants;
use Tests\TestCase;

/**
 * Phase 3 §12 — order depth: hold/resume, course sequencing, and recorded
 * kitchen amendments for already-sent items.
 */
class RestaurantOrderDepthTest extends TestCase
{
    use ProvisionsTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CommercialCatalogSeeder::class);
    }

    /** @return array{0:Tenant,1:Outlet,2:MenuItem} */
    private function restaurant(string $slug): array
    {
        $tenant = $this->makeTenant($slug);
        $version = Plan::where('key', 'restaurant_pro')->first()->versions()->where('version', 1)->first();

        return $this->withinTenant($tenant, function () use ($tenant, $version) {
            Subscription::create(['plan_version_id' => $version->id, 'state' => 'active', 'current_period_end' => now()->addMonth()]);
            $outlet = Outlet::create(['tenant_id' => $tenant->id, 'name' => $tenant->slug.' Main', 'type' => 'restaurant']);
            $cat = MenuCategory::create(['tenant_id' => $tenant->id, 'outlet_id' => $outlet->id, 'name' => 'Food']);
            $item = MenuItem::create(['tenant_id' => $tenant->id, 'menu_category_id' => $cat->id, 'name' => 'Dish', 'base_price_minor' => 10000]);

            return [$tenant, $outlet, $item];
        });
    }

    public function test_held_order_cannot_be_sent_until_resumed(): void
    {
        [$tenant, $outlet, $item] = $this->restaurant('depth_a');

        $this->withinTenant($tenant, function () use ($tenant, $outlet, $item) {
            $orders = app(OrderService::class);
            $kitchen = app(KitchenService::class);
            $order = $orders->open($tenant, $outlet->id, 'dine_in');
            $orders->addItem($order, $item, 1);

            $orders->hold($order);
            $this->assertTrue($order->refresh()->isHeld());

            try {
                $kitchen->sendToKitchen($order->refresh());
                $this->fail('Expected held order to block send.');
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('Resume', $e->getMessage());
            }

            $orders->resume($order->refresh());
            $ticket = $kitchen->sendToKitchen($order->refresh());
            $this->assertSame('order', $ticket->kind);
        });
    }

    public function test_course_sequencing_sends_only_that_course(): void
    {
        [$tenant, $outlet, $item] = $this->restaurant('depth_b');

        $this->withinTenant($tenant, function () use ($tenant, $outlet, $item) {
            $orders = app(OrderService::class);
            $kitchen = app(KitchenService::class);
            $order = $orders->open($tenant, $outlet->id, 'dine_in');
            $orders->addItem($order, $item, 1, null, [], null, 1); // starter
            $orders->addItem($order, $item, 1, null, [], null, 2); // main

            $kitchen->sendCourse($order->refresh(), 1);

            $this->assertSame(1, $order->lines()->where('status', 'sent')->count());
            $this->assertSame(1, $order->lines()->where('status', 'draft')->count());

            $kitchen->sendCourse($order->refresh(), 2);
            $this->assertSame(2, $order->lines()->where('status', 'sent')->count());
        });
    }

    public function test_cancelling_a_sent_item_routes_an_amendment_ticket(): void
    {
        [$tenant, $outlet, $item] = $this->restaurant('depth_c');

        $this->withinTenant($tenant, function () use ($tenant, $outlet, $item) {
            $orders = app(OrderService::class);
            $kitchen = app(KitchenService::class);
            $order = $orders->open($tenant, $outlet->id, 'dine_in');
            $line = $orders->addItem($order, $item, 1);
            $kitchen->sendToKitchen($order->refresh());

            // A sent line cannot be silently voided.
            try {
                $orders->voidLine($order->refresh(), $line->refresh());
                $this->fail('Expected sent line to require an amendment.');
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('amendment', $e->getMessage());
            }

            $before = $order->refresh()->total_minor;
            $ticket = $kitchen->amendSentLine($order->refresh(), $line->refresh(), 'guest changed mind');

            $this->assertSame('amendment', $ticket->kind);
            $this->assertSame(1, KitchenTicket::query()->where('kind', 'amendment')->count());
            $this->assertSame('void', $line->refresh()->status);
            $this->assertLessThan($before, $order->refresh()->total_minor);
        });
    }
}
