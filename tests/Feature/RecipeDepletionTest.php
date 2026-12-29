<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Commercial\Models\Plan;
use App\Domain\Commercial\Models\Subscription;
use App\Domain\Inventory\Models\InventoryItem;
use App\Domain\Inventory\Models\Recipe;
use App\Domain\Inventory\Models\StockLocation;
use App\Domain\Inventory\Services\RecipeService;
use App\Domain\Inventory\Services\StockService;
use App\Domain\Restaurant\Models\MenuCategory;
use App\Domain\Restaurant\Models\MenuItem;
use App\Domain\Restaurant\Services\OrderService;
use App\Domain\Restaurant\Services\PaymentService;
use App\Domain\Tenancy\Models\Outlet;
use Database\Seeders\CommercialCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ProvisionsTenants;
use Tests\TestCase;

/**
 * AT-05 stock loop — paying a dine-in order depletes recipe ingredients from the
 * outlet's stock location exactly once, so expected stock matches.
 */
class RecipeDepletionTest extends TestCase
{
    use ProvisionsTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CommercialCatalogSeeder::class);
    }

    public function test_paying_an_order_depletes_recipe_stock_once(): void
    {
        $tenant = $this->makeTenant('bistro');
        $version = Plan::where('key', 'restaurant_pro')->first()->versions()->where('version', 1)->first();

        $this->withinTenant($tenant, function () use ($tenant, $version) {
            Subscription::create(['plan_version_id' => $version->id, 'state' => 'active', 'current_period_end' => now()->addMonth()]);

            $outlet = Outlet::create(['tenant_id' => $tenant->id, 'name' => 'Café', 'type' => 'cafe']);
            $location = StockLocation::create(['tenant_id' => $tenant->id, 'outlet_id' => $outlet->id, 'name' => 'Café store', 'type' => 'kitchen', 'is_default' => true]);

            $beans = InventoryItem::create(['tenant_id' => $tenant->id, 'name' => 'Coffee beans', 'base_unit' => 'g', 'last_cost_minor' => 2]);
            $cat = MenuCategory::create(['tenant_id' => $tenant->id, 'outlet_id' => $outlet->id, 'name' => 'Coffee']);
            $macchiato = MenuItem::create(['tenant_id' => $tenant->id, 'menu_category_id' => $cat->id, 'name' => 'Macchiato', 'base_price_minor' => 5000]);

            $recipe = Recipe::create(['tenant_id' => $tenant->id, 'menu_item_id' => $macchiato->id, 'yield_qty' => 1]);
            $recipe->components()->create(['tenant_id' => $tenant->id, 'inventory_item_id' => $beans->id, 'quantity_base' => 18]); // 18 g/cup

            $stock = app(StockService::class);
            $stock->record($beans, $location, 'opening', 1000, 'opening:beans', 2);
            $this->assertSame(1000, $stock->onHand($beans->id, $location->id));

            // Sell 2 macchiatos and pay in full → OrderPaid → depletion listener.
            $orders = app(OrderService::class);
            $payments = app(PaymentService::class);
            $order = $orders->open($tenant, $outlet->id, 'dine_in');
            $orders->addItem($order, $macchiato, 2);
            $order->refresh();

            $payments->capture($order, 'cash', $order->total_minor, 'pay-1');

            // 2 cups × 18 g = 36 g consumed.
            $this->assertSame(964, $stock->onHand($beans->id, $location->id));

            // Re-running depletion for the same order is a no-op (idempotent per line).
            app(RecipeService::class)->depleteForOrder($order->refresh(), $location);
            $this->assertSame(964, $stock->onHand($beans->id, $location->id));
        });
    }
}
