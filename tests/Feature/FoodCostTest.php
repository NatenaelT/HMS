<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Commercial\Models\Plan;
use App\Domain\Commercial\Models\Subscription;
use App\Domain\Inventory\Models\InventoryItem;
use App\Domain\Inventory\Models\Recipe;
use App\Domain\Inventory\Services\FoodCostService;
use App\Domain\Restaurant\Models\MenuCategory;
use App\Domain\Restaurant\Models\MenuItem;
use App\Domain\Tenancy\Models\Outlet;
use Database\Seeders\CommercialCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ProvisionsTenants;
use Tests\TestCase;

/**
 * Phase 3 §9 / §42 — food costing & profitability derived from recipe cost.
 */
class FoodCostTest extends TestCase
{
    use ProvisionsTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CommercialCatalogSeeder::class);
    }

    public function test_costing_computes_food_cost_profit_and_margin(): void
    {
        $tenant = $this->makeTenant('cost_a');
        $version = Plan::where('key', 'restaurant_pro')->first()->versions()->where('version', 1)->first();

        $this->withinTenant($tenant, function () use ($tenant, $version) {
            Subscription::create(['plan_version_id' => $version->id, 'state' => 'active', 'current_period_end' => now()->addMonth()]);
            $outlet = Outlet::create(['tenant_id' => $tenant->id, 'name' => 'Café', 'type' => 'cafe']);

            $beans = InventoryItem::create(['tenant_id' => $tenant->id, 'name' => 'Coffee beans', 'base_unit' => 'g', 'last_cost_minor' => 2]);
            $cat = MenuCategory::create(['tenant_id' => $tenant->id, 'outlet_id' => $outlet->id, 'name' => 'Coffee']);
            $item = MenuItem::create(['tenant_id' => $tenant->id, 'menu_category_id' => $cat->id, 'name' => 'Macchiato', 'base_price_minor' => 5000, 'prep_cost_minor' => 1000]);

            $recipe = Recipe::create(['tenant_id' => $tenant->id, 'menu_item_id' => $item->id, 'yield_qty' => 1]);
            $recipe->components()->create(['tenant_id' => $tenant->id, 'inventory_item_id' => $beans->id, 'quantity_base' => 18]);

            $c = app(FoodCostService::class)->costing($item->refresh());

            $this->assertSame(36, $c['food_cost_minor']);        // 18 g × 2
            $this->assertSame(1000, $c['prep_cost_minor']);
            $this->assertSame(1036, $c['total_cost_minor']);
            $this->assertSame(5000, $c['selling_price_minor']);
            $this->assertSame(3964, $c['gross_profit_minor']);
            $this->assertSame(7928, $c['margin_bps']);           // 3964/5000
            $this->assertSame(2072, $c['food_cost_bps']);        // 1036/5000
            $this->assertTrue($c['has_recipe']);
        });
    }

    public function test_costing_uses_promotional_selling_price(): void
    {
        $tenant = $this->makeTenant('cost_b');
        $version = Plan::where('key', 'restaurant_pro')->first()->versions()->where('version', 1)->first();

        $this->withinTenant($tenant, function () use ($tenant, $version) {
            Subscription::create(['plan_version_id' => $version->id, 'state' => 'active', 'current_period_end' => now()->addMonth()]);
            $outlet = Outlet::create(['tenant_id' => $tenant->id, 'name' => 'Café', 'type' => 'cafe']);
            $beans = InventoryItem::create(['tenant_id' => $tenant->id, 'name' => 'Beans', 'base_unit' => 'g', 'last_cost_minor' => 2]);
            $cat = MenuCategory::create(['tenant_id' => $tenant->id, 'outlet_id' => $outlet->id, 'name' => 'Coffee']);
            $item = MenuItem::create(['tenant_id' => $tenant->id, 'menu_category_id' => $cat->id, 'name' => 'Latte', 'base_price_minor' => 5000, 'promo_price_minor' => 4000]);
            $recipe = Recipe::create(['tenant_id' => $tenant->id, 'menu_item_id' => $item->id, 'yield_qty' => 1]);
            $recipe->components()->create(['tenant_id' => $tenant->id, 'inventory_item_id' => $beans->id, 'quantity_base' => 18]);

            $c = app(FoodCostService::class)->costing($item->refresh());
            $this->assertSame(4000, $c['selling_price_minor']);
            $this->assertSame(3964, $c['gross_profit_minor']);   // 4000 − 36
        });
    }

    public function test_item_without_recipe_reports_zero_food_cost(): void
    {
        $tenant = $this->makeTenant('cost_c');
        $version = Plan::where('key', 'restaurant_pro')->first()->versions()->where('version', 1)->first();

        $this->withinTenant($tenant, function () use ($tenant, $version) {
            Subscription::create(['plan_version_id' => $version->id, 'state' => 'active', 'current_period_end' => now()->addMonth()]);
            $outlet = Outlet::create(['tenant_id' => $tenant->id, 'name' => 'Bar', 'type' => 'bar']);
            $cat = MenuCategory::create(['tenant_id' => $tenant->id, 'outlet_id' => $outlet->id, 'name' => 'Bottled']);
            $item = MenuItem::create(['tenant_id' => $tenant->id, 'menu_category_id' => $cat->id, 'name' => 'Soda', 'base_price_minor' => 3000]);

            $c = app(FoodCostService::class)->costing($item->refresh());
            $this->assertSame(0, $c['food_cost_minor']);
            $this->assertFalse($c['has_recipe']);

            $agg = app(FoodCostService::class)->categoryCosting($cat->refresh());
            $this->assertSame(0, $agg['items']);
        });
    }
}
