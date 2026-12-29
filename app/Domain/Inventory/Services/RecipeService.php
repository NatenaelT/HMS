<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Services;

use App\Domain\Inventory\Models\Recipe;
use App\Domain\Inventory\Models\StockLocation;
use App\Domain\Restaurant\Models\Order;
use Illuminate\Support\Facades\DB;

/**
 * Recipe-driven stock depletion (INV-01 conversion, closes AT-05). When a POS
 * order is paid, each sold line with a recipe issues its ingredients from the
 * outlet's stock location as consumption movements — idempotent per order line,
 * so re-processing a paid order depletes nothing twice.
 */
class RecipeService
{
    public function __construct(private readonly StockService $stock) {}

    public function depleteForOrder(Order $order, StockLocation $location): int
    {
        $lines = $order->lines()->where('status', '!=', 'void')->whereNotNull('menu_item_id')->get();
        $issued = 0;

        DB::transaction(function () use ($lines, $location, $order, &$issued) {
            foreach ($lines as $line) {
                $recipe = Recipe::query()->where('menu_item_id', $line->menu_item_id)->where('is_active', true)->with('components.item')->first();
                if ($recipe === null) {
                    continue;
                }

                $yield = max(1, (int) $recipe->yield_qty);

                foreach ($recipe->components as $component) {
                    $qty = intdiv((int) $component->quantity_base * (int) $line->quantity, $yield);
                    if ($qty <= 0) {
                        continue;
                    }

                    $this->stock->record(
                        $component->item, $location, 'consumption', -$qty,
                        "recipe:{$order->tenant_id}:{$line->id}:{$component->inventory_item_id}",
                        $component->item->last_cost_minor, "Sale {$order->number}",
                        force: true, // sales deplete even into backorder; shortfalls surface in reports
                    );
                    $issued++;
                }
            }
        });

        return $issued;
    }
}
