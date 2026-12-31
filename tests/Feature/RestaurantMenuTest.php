<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Commercial\Models\Plan;
use App\Domain\Commercial\Models\Subscription;
use App\Domain\Restaurant\Models\MenuItem;
use App\Domain\Restaurant\Models\ModifierGroup;
use App\Domain\Restaurant\Services\MenuService;
use App\Domain\Restaurant\Services\OrderService;
use App\Domain\Tenancy\Models\Outlet;
use App\Domain\Tenancy\Models\Tenant;
use Database\Seeders\CommercialCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\Concerns\ProvisionsTenants;
use Tests\TestCase;

/**
 * Phase 3 §7–8 — menu/product depth and modifier-group selection rules, plus
 * cross-tenant isolation of the new menu tables (NFR-01).
 */
class RestaurantMenuTest extends TestCase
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

    public function test_product_stores_full_attribute_set(): void
    {
        [$tenant, $outlet] = $this->restaurant('menu_a');

        $this->withinTenant($tenant, function () use ($outlet) {
            $menu = app(MenuService::class);
            $cat = $menu->createCategory($outlet->id, 'Mains', ['name_am' => 'ዋና ምግቦች', 'menu_type' => 'dinner']);
            $sub = $menu->createCategory($outlet->id, 'Grills', ['parent_id' => $cat->id]);
            $item = $menu->createItem($cat->id, 'Doro Wot', 20000, [
                'name_am' => 'ዶሮ ወጥ',
                'code' => 'DW-01',
                'description' => 'Spicy chicken stew',
                'description_am' => 'በርበሬ የተሰራ የዶሮ ወጥ',
                'prep_cost_minor' => 7000,
                'prep_minutes' => 25,
                'unit' => 'plate',
                'allergens' => ['egg'],
                'dietary' => ['halal'],
                'room_service_eligible' => true,
            ]);

            $this->assertSame('ዶሮ ወጥ', $item->name_am);
            $this->assertSame('DW-01', $item->code);
            $this->assertSame(7000, $item->prep_cost_minor);
            $this->assertSame(['egg'], $item->allergens);
            $this->assertSame(['halal'], $item->dietary);
            $this->assertTrue($item->room_service_eligible);
            $this->assertSame($cat->id, $sub->parent->id);
            $this->assertSame('dinner', $cat->menu_type);
        });
    }

    public function test_promo_price_is_charged_when_lower(): void
    {
        [$tenant, $outlet] = $this->restaurant('menu_b');

        $this->withinTenant($tenant, function () use ($tenant, $outlet) {
            $menu = app(MenuService::class);
            $cat = $menu->createCategory($outlet->id, 'Drinks');
            $item = $menu->createItem($cat->id, 'Macchiato', 5000);
            $menu->setPromoPrice($item, 3500);

            $this->assertSame(3500, $item->refresh()->sellingPriceMinor());

            $order = app(OrderService::class)->open($tenant, $outlet->id, 'counter');
            $line = app(OrderService::class)->addItem($order, $item->refresh(), 2);
            $this->assertSame(3500, $line->unit_price_minor);
            $this->assertSame(7000, $line->line_total_minor);
        });
    }

    public function test_sold_out_item_cannot_be_ordered(): void
    {
        [$tenant, $outlet] = $this->restaurant('menu_c');

        $this->withinTenant($tenant, function () use ($tenant, $outlet) {
            $menu = app(MenuService::class);
            $cat = $menu->createCategory($outlet->id, 'Mains');
            $item = $menu->createItem($cat->id, 'Tibs', 18000);
            $menu->setSoldOut($item, true);

            $order = app(OrderService::class)->open($tenant, $outlet->id, 'counter');

            $this->expectException(RuntimeException::class);
            app(OrderService::class)->addItem($order, $item->refresh(), 1);
        });
    }

    public function test_required_modifier_group_min_and_max_enforced(): void
    {
        [$tenant, $outlet] = $this->restaurant('menu_d');

        $this->withinTenant($tenant, function () use ($tenant, $outlet) {
            $menu = app(MenuService::class);
            $orders = app(OrderService::class);
            $cat = $menu->createCategory($outlet->id, 'Burgers');
            $item = $menu->createItem($cat->id, 'Cheeseburger', 25000);

            $cooking = $menu->createModifierGroup('Cooking preference', ['is_required' => true, 'min_select' => 1, 'max_select' => 1]);
            $rare = $menu->addModifier($cooking, 'Rare');
            $well = $menu->addModifier($cooking, 'Well done');
            $extras = $menu->createModifierGroup('Extras', ['max_select' => 2]);
            $bacon = $menu->addModifier($extras, 'Bacon', 3000);
            $menu->attachModifierGroup($item, $cooking);
            $menu->attachModifierGroup($item, $extras, 1);

            $order = $orders->open($tenant, $outlet->id, 'counter');

            // Missing the required cooking preference → rejected.
            try {
                $orders->addItem($order, $item->refresh(), 1, null, [$bacon->id]);
                $this->fail('Expected required-group violation.');
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('Cooking preference', $e->getMessage());
            }

            // Too many in a single-select group → rejected.
            try {
                $orders->addItem($order, $item->refresh(), 1, null, [$rare->id, $well->id]);
                $this->fail('Expected max-select violation.');
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('at most', $e->getMessage());
            }

            // Valid selection → line created and priced with the modifier delta.
            $line = $orders->addItem($order, $item->refresh(), 1, null, [$well->id, $bacon->id]);
            $this->assertSame(28000, $line->line_total_minor); // 250.00 + 30.00 bacon
            $this->assertSame(2, $line->modifiers()->count());
        });
    }

    public function test_modifier_not_offered_for_item_is_rejected(): void
    {
        [$tenant, $outlet] = $this->restaurant('menu_e');

        $this->withinTenant($tenant, function () use ($tenant, $outlet) {
            $menu = app(MenuService::class);
            $orders = app(OrderService::class);
            $cat = $menu->createCategory($outlet->id, 'Pizza');
            $pizza = $menu->createItem($cat->id, 'Margherita', 30000);

            $toppings = $menu->createModifierGroup('Toppings', ['max_select' => 3]);
            $menu->addModifier($toppings, 'Olives', 2000);
            $menu->attachModifierGroup($pizza, $toppings);

            // A modifier from a group that is NOT attached to this item must be
            // rejected — guests cannot inject arbitrary priced modifiers (§31).
            $sauces = $menu->createModifierGroup('Sauces');
            $garlic = $menu->addModifier($sauces, 'Garlic dip', 1500);

            $order = $orders->open($tenant, $outlet->id, 'counter');

            $this->expectException(RuntimeException::class);
            $orders->addItem($order, $pizza->refresh(), 1, null, [$garlic->id]);
        });
    }

    public function test_menu_tables_are_tenant_isolated(): void
    {
        [$tenantA, $outletA] = $this->restaurant('menu_f');
        [$tenantB] = $this->restaurant('menu_g');

        $foreign = $this->withinTenant($tenantA, function () use ($outletA) {
            $menu = app(MenuService::class);
            $cat = $menu->createCategory($outletA->id, 'Secret');
            $item = $menu->createItem($cat->id, 'Secret dish', 9999);
            $group = $menu->createModifierGroup('Secret group');

            return ['item' => $item->id, 'group' => $group->id];
        });

        $this->withinTenant($tenantB, function () use ($foreign) {
            $this->assertSame(0, MenuItem::query()->count());
            $this->assertSame(0, ModifierGroup::query()->count());
            $this->assertNull(MenuItem::query()->find($foreign['item']));
            $this->assertNull(ModifierGroup::query()->find($foreign['group']));
        });
    }
}
