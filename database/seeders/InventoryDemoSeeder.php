<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Inventory\Models\InventoryItem;
use App\Domain\Inventory\Models\Recipe;
use App\Domain\Inventory\Models\StockLocation;
use App\Domain\Inventory\Models\Supplier;
use App\Domain\Inventory\Services\StockService;
use App\Domain\Restaurant\Models\MenuItem;
use App\Domain\Tenancy\Models\Outlet;
use App\Domain\Tenancy\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Seeder;

/**
 * Sample ingredients, a store, opening stock and a few recipes so the inventory
 * + recipe-depletion slice is demonstrable. ETB minor units; quantities in base
 * units (g/ml/each). Tenant-scoped.
 */
class InventoryDemoSeeder extends Seeder
{
    public function run(): void
    {
        $context = app(TenantContext::class);
        $stock = app(StockService::class);

        // Addis Grand Terrace Restaurant (hotel_pro has inventory).
        $this->forTenant($context, $stock, 'addisgrand', 'Terrace Restaurant', [
            'Coffee beans' => ['g', 50000, 3],
            'Berbere' => ['g', 20000, 5],
            'Eggs' => ['each', 300, 1200],
        ], [
            'Macchiato' => [['Coffee beans', 18]],
            'Doro Wot' => [['Berbere', 25], ['Eggs', 1]],
        ]);

        // Lalibela Café (restaurant_lite has no inventory entitlement, but the
        // data seeds fine; depletion simply stays off until upgraded).
        $this->forTenant($context, $stock, 'lalibelacafe', 'Lalibela Café', [
            'Coffee beans' => ['g', 40000, 3],
        ], [
            'Buna (Macchiato)' => [['Coffee beans', 16]],
        ]);
    }

    /**
     * @param  array<string, array{0:string,1:int,2:int}>  $items  name => [unit, openingQty, costPerBase]
     * @param  array<string, array<int, array{0:string,1:int}>>  $recipes  menuItem => [[ingredient, qtyPerYield], ...]
     */
    private function forTenant(TenantContext $context, StockService $stock, string $slug, string $outletName, array $items, array $recipes): void
    {
        $tenant = Tenant::where('slug', $slug)->first();
        if ($tenant === null) {
            return;
        }

        $context->withTenant($tenant, function () use ($tenant, $stock, $outletName, $items, $recipes) {
            $outlet = Outlet::where('name', $outletName)->first();
            if ($outlet === null) {
                return;
            }

            $location = StockLocation::firstOrCreate(
                ['tenant_id' => $tenant->id, 'outlet_id' => $outlet->id, 'name' => $outletName.' store'],
                ['type' => 'kitchen', 'is_default' => true],
            );

            Supplier::firstOrCreate(['tenant_id' => $tenant->id, 'name' => 'Addis Provisions PLC'], ['terms' => 'Net 15']);

            $itemModels = [];
            foreach ($items as $name => [$unit, $opening, $cost]) {
                $item = InventoryItem::firstOrCreate(
                    ['tenant_id' => $tenant->id, 'name' => $name],
                    ['base_unit' => $unit, 'last_cost_minor' => $cost, 'min_qty_base' => 1000],
                );
                $itemModels[$name] = $item;

                // Opening balance (idempotent).
                $stock->record($item, $location, 'opening', $opening, "seed-opening:{$tenant->id}:{$item->id}", $cost);
            }

            foreach ($recipes as $menuName => $components) {
                $menuItem = MenuItem::where('name', $menuName)->first();
                if ($menuItem === null) {
                    continue;
                }

                $recipe = Recipe::firstOrCreate(
                    ['tenant_id' => $tenant->id, 'menu_item_id' => $menuItem->id],
                    ['yield_qty' => 1],
                );

                foreach ($components as [$ingredient, $qty]) {
                    if (isset($itemModels[$ingredient])) {
                        $recipe->components()->firstOrCreate(
                            ['inventory_item_id' => $itemModels[$ingredient]->id],
                            ['quantity_base' => $qty],
                        );
                    }
                }
            }
        });
    }
}
