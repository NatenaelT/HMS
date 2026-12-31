<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Services;

use App\Domain\Inventory\Models\Recipe;
use App\Domain\Restaurant\Models\MenuCategory;
use App\Domain\Restaurant\Models\MenuItem;

/**
 * Food costing & profitability (spec §9, §42). Computes estimated ingredient
 * cost from the active recipe's components (quantity × ingredient last cost ÷
 * yield), then gross profit, margin and food-cost percentage against the item's
 * current selling price. Results are clearly labelled estimates derived from
 * configured recipe costs — not actual accounting profitability (§42).
 *
 * All amounts are integer minor units; percentages are basis points (1% = 100bps).
 * Operates within the active tenant context.
 */
final class FoodCostService
{
    /** Estimated ingredient cost for one sold unit of the item, in minor units. */
    public function estimatedFoodCostMinor(MenuItem $item): int
    {
        $recipe = Recipe::query()
            ->where('menu_item_id', $item->id)
            ->where('is_active', true)
            ->with('components.item')
            ->first();

        if ($recipe === null) {
            return 0;
        }

        $yield = max(1, (int) $recipe->yield_qty);
        $total = 0;

        foreach ($recipe->components as $component) {
            $total += (int) $component->quantity_base * (int) ($component->item->last_cost_minor ?? 0);
        }

        return intdiv($total, $yield);
    }

    /**
     * Full costing snapshot for one item.
     *
     * @return array{
     *   menu_item_id:int, name:string, selling_price_minor:int, food_cost_minor:int,
     *   prep_cost_minor:int, total_cost_minor:int, gross_profit_minor:int,
     *   margin_bps:int, food_cost_bps:int, has_recipe:bool
     * }
     */
    public function costing(MenuItem $item): array
    {
        $food = $this->estimatedFoodCostMinor($item);
        $prep = (int) ($item->prep_cost_minor ?? 0);
        $selling = $item->sellingPriceMinor();
        $totalCost = $food + $prep;
        $gross = $selling - $totalCost;

        return [
            'menu_item_id' => (int) $item->id,
            'name' => (string) $item->name,
            'selling_price_minor' => $selling,
            'food_cost_minor' => $food,
            'prep_cost_minor' => $prep,
            'total_cost_minor' => $totalCost,
            'gross_profit_minor' => $gross,
            'margin_bps' => $selling > 0 ? intdiv($gross * 10000, $selling) : 0,
            'food_cost_bps' => $selling > 0 ? intdiv($totalCost * 10000, $selling) : 0,
            'has_recipe' => $food > 0,
        ];
    }

    /**
     * Aggregate food-cost percentage for a category, weighted by selling price
     * across items that have a recipe (spec §42 category profitability).
     *
     * @return array{items:int, selling_price_minor:int, total_cost_minor:int, food_cost_bps:int}
     */
    public function categoryCosting(MenuCategory $category): array
    {
        $items = MenuItem::query()->where('menu_category_id', $category->id)->get();

        $selling = 0;
        $cost = 0;
        $withRecipe = 0;

        foreach ($items as $item) {
            $c = $this->costing($item);
            if (! $c['has_recipe']) {
                continue;
            }
            $withRecipe++;
            $selling += $c['selling_price_minor'];
            $cost += $c['total_cost_minor'];
        }

        return [
            'items' => $withRecipe,
            'selling_price_minor' => $selling,
            'total_cost_minor' => $cost,
            'food_cost_bps' => $selling > 0 ? intdiv($cost * 10000, $selling) : 0,
        ];
    }
}
