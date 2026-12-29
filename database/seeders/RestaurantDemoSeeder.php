<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Restaurant\Models\DiningTable;
use App\Domain\Restaurant\Models\MenuCategory;
use App\Domain\Restaurant\Models\MenuItem;
use App\Domain\Restaurant\Models\Modifier;
use App\Domain\Tenancy\Models\Outlet;
use App\Domain\Tenancy\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Seeder;

/**
 * Sample restaurant menus and floor plans for the two fictional tenants, so the
 * POS/KDS slice is demonstrable. Prices are ETB minor units. All tenant-scoped.
 *
 * Item shape: ['name', priceMinor, [variants => [name, delta]], [modifiers]].
 */
class RestaurantDemoSeeder extends Seeder
{
    public function run(): void
    {
        $context = app(TenantContext::class);

        $this->forTenant($context, 'addisgrand', 'Terrace Restaurant', [
            'Starters' => [
                ['Sambusa', 6000, [], ['Extra spicy']],
                ['Timatim Salata', 9000, [], []],
            ],
            'Mains' => [
                ['Doro Wot', 28000, [], ['Extra egg', 'No berbere']],
                ['Tibs', 32000, [['Beef', 0], ['Lamb', 4000]], []],
            ],
            'Drinks' => [
                ['Macchiato', 5500, [], []],
                ['Bottled Water', 3000, [], []],
            ],
        ], tables: 12);

        $this->forTenant($context, 'lalibelacafe', 'Lalibela Café', [
            'Coffee' => [
                ['Buna (Macchiato)', 4000, [], []],
                ['Espresso', 3500, [['Single', 0], ['Double', 1500]], []],
            ],
            'Pastries' => [
                ['Baklava', 7000, [], []],
            ],
        ], tables: 6);
    }

    /** @param array<string, array<int, array{0:string,1:int,2:array,3:array}>> $menu */
    private function forTenant(TenantContext $context, string $slug, string $outletName, array $menu, int $tables): void
    {
        $tenant = Tenant::where('slug', $slug)->first();
        if ($tenant === null) {
            return;
        }

        $context->withTenant($tenant, function () use ($tenant, $outletName, $menu, $tables) {
            $outlet = Outlet::where('name', $outletName)->first();
            if ($outlet === null) {
                return;
            }

            $sort = 0;
            $sharedModifiers = [
                'Extra spicy' => 0,
                'Extra egg' => 5000,
                'No berbere' => 0,
            ];

            foreach ($menu as $categoryName => $items) {
                $category = MenuCategory::firstOrCreate(
                    ['tenant_id' => $tenant->id, 'name' => $categoryName],
                    ['outlet_id' => $outlet->id, 'sort' => $sort++],
                );

                foreach ($items as [$name, $price, $variants, $modifierNames]) {
                    $item = MenuItem::firstOrCreate(
                        ['tenant_id' => $tenant->id, 'menu_category_id' => $category->id, 'name' => $name],
                        ['base_price_minor' => $price],
                    );

                    foreach ($variants as [$vName, $delta]) {
                        $item->variants()->firstOrCreate(['name' => $vName], ['price_delta_minor' => $delta]);
                    }

                    foreach ($modifierNames as $mName) {
                        Modifier::firstOrCreate(
                            ['tenant_id' => $tenant->id, 'name' => $mName],
                            ['price_delta_minor' => $sharedModifiers[$mName] ?? 0],
                        );
                    }
                }
            }

            for ($i = 1; $i <= $tables; $i++) {
                DiningTable::firstOrCreate(
                    ['tenant_id' => $tenant->id, 'outlet_id' => $outlet->id, 'name' => 'T'.$i],
                    ['seats' => 4],
                );
            }
        });
    }
}
