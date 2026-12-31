<?php

declare(strict_types=1);

namespace App\Domain\Restaurant\Services;

use App\Domain\Restaurant\Exceptions\TableException;
use App\Domain\Restaurant\Models\MenuCategory;
use App\Domain\Restaurant\Models\MenuItem;
use App\Domain\Restaurant\Models\Modifier;
use App\Domain\Restaurant\Models\ModifierGroup;
use Illuminate\Support\Facades\DB;

/**
 * Menu, product and modifier-group management (spec §6–8). Operates within the
 * active tenant context; every row is tenant-scoped by `BelongsToTenant`. The
 * selection configuration a guest picks is snapshotted onto the order line at
 * order time (see OrderService), so later edits here never rewrite history (§8).
 */
final class MenuService
{
    public function createCategory(int $outletId, string $name, array $attrs = []): MenuCategory
    {
        $type = $attrs['menu_type'] ?? 'all';
        if (! in_array($type, MenuCategory::MENU_TYPES, true)) {
            throw new TableException("Unknown menu type '{$type}'.");
        }

        return MenuCategory::create([
            'outlet_id' => $outletId,
            'parent_id' => $attrs['parent_id'] ?? null,
            'name' => $name,
            'name_am' => $attrs['name_am'] ?? null,
            'menu_type' => $type,
            'sort' => $attrs['sort'] ?? 0,
            'is_active' => $attrs['is_active'] ?? true,
        ]);
    }

    /** @param array<string,mixed> $attrs */
    public function createItem(int $categoryId, string $name, int $basePriceMinor, array $attrs = []): MenuItem
    {
        return MenuItem::create(array_merge([
            'menu_category_id' => $categoryId,
            'name' => $name,
            'base_price_minor' => $basePriceMinor,
        ], $this->itemAttrs($attrs)));
    }

    /** @param array<string,mixed> $attrs */
    public function updateItem(MenuItem $item, array $attrs): MenuItem
    {
        $item->update($this->itemAttrs($attrs));

        return $item->refresh();
    }

    public function setSoldOut(MenuItem $item, bool $soldOut): MenuItem
    {
        $item->update(['is_sold_out' => $soldOut]);

        return $item->refresh();
    }

    public function setPromoPrice(MenuItem $item, ?int $promoPriceMinor): MenuItem
    {
        if ($promoPriceMinor !== null && $promoPriceMinor < 0) {
            throw new TableException('Promotional price cannot be negative.');
        }
        $item->update(['promo_price_minor' => $promoPriceMinor]);

        return $item->refresh();
    }

    public function createModifierGroup(string $name, array $attrs = []): ModifierGroup
    {
        $min = (int) ($attrs['min_select'] ?? 0);
        $max = $attrs['max_select'] ?? null;
        if ($max !== null && (int) $max < $min) {
            throw new TableException('max_select cannot be less than min_select.');
        }

        return ModifierGroup::create([
            'outlet_id' => $attrs['outlet_id'] ?? null,
            'name' => $name,
            'name_am' => $attrs['name_am'] ?? null,
            'is_required' => $attrs['is_required'] ?? false,
            'min_select' => $min,
            'max_select' => $max !== null ? (int) $max : null,
            'sort' => $attrs['sort'] ?? 0,
        ]);
    }

    public function addModifier(ModifierGroup $group, string $name, int $priceDeltaMinor = 0, array $attrs = []): Modifier
    {
        return Modifier::create([
            'modifier_group_id' => $group->id,
            'name' => $name,
            'name_am' => $attrs['name_am'] ?? null,
            'price_delta_minor' => $priceDeltaMinor,
            'sort' => $attrs['sort'] ?? 0,
        ]);
    }

    /** Attach a modifier group to an item (idempotent); tenant_id is set on the pivot. */
    public function attachModifierGroup(MenuItem $item, ModifierGroup $group, int $sort = 0): void
    {
        DB::transaction(function () use ($item, $group, $sort) {
            $item->modifierGroups()->syncWithoutDetaching([
                $group->id => ['tenant_id' => $item->tenant_id, 'sort' => $sort],
            ]);
        });
    }

    public function detachModifierGroup(MenuItem $item, ModifierGroup $group): void
    {
        $item->modifierGroups()->detach($group->id);
    }

    /** @param array<string,mixed> $attrs */
    private function itemAttrs(array $attrs): array
    {
        return array_filter([
            'menu_category_id' => $attrs['menu_category_id'] ?? null,
            'station_id' => $attrs['station_id'] ?? null,
            'code' => $attrs['code'] ?? null,
            'name_am' => $attrs['name_am'] ?? null,
            'description' => $attrs['description'] ?? null,
            'description_am' => $attrs['description_am'] ?? null,
            'unit' => $attrs['unit'] ?? null,
            'photo_path' => $attrs['photo_path'] ?? null,
            'prep_cost_minor' => $attrs['prep_cost_minor'] ?? null,
            'promo_price_minor' => $attrs['promo_price_minor'] ?? null,
            'prep_minutes' => $attrs['prep_minutes'] ?? null,
            'tax_class' => $attrs['tax_class'] ?? null,
            'service_charge_eligible' => $attrs['service_charge_eligible'] ?? null,
            'is_available' => $attrs['is_available'] ?? null,
            'is_sold_out' => $attrs['is_sold_out'] ?? null,
            'delivery_eligible' => $attrs['delivery_eligible'] ?? null,
            'takeaway_eligible' => $attrs['takeaway_eligible'] ?? null,
            'room_service_eligible' => $attrs['room_service_eligible'] ?? null,
            'dietary' => $attrs['dietary'] ?? null,
            'allergens' => $attrs['allergens'] ?? null,
        ], static fn ($v) => $v !== null);
    }
}
