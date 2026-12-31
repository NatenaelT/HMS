<?php

declare(strict_types=1);

namespace App\Domain\Web\Services;

use App\Domain\Restaurant\Models\DiningTable;
use App\Domain\Restaurant\Models\MenuItem;
use App\Domain\Tenancy\Models\Outlet;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Public digital menu by QR token (WEB-03). A token resolves exactly one outlet
 * within the host's tenant; an unknown/blank token resolves nothing (rejected).
 * Only available items are shown, with snapshot prices.
 */
class PublicMenuService
{
    public function outletForToken(string $token): ?Outlet
    {
        if ($token === '') {
            return null;
        }

        return Outlet::query()->where('menu_token', $token)->where('status', 'active')->first();
    }

    /**
     * Resolve a dining table by its QR token within the host's tenant (spec §31).
     * The token is tenant-unique and unguessable; a blank/unknown token, an
     * inactive table or an inactive outlet resolves nothing (rejected).
     */
    public function tableForToken(string $token): ?DiningTable
    {
        if ($token === '') {
            return null;
        }

        $table = DiningTable::query()->where('qr_token', $token)->where('is_active', true)->first();
        if ($table === null) {
            return null;
        }

        $outlet = Outlet::query()->where('id', $table->outlet_id)->where('status', 'active')->first();

        return $outlet !== null ? $table : null;
    }

    /** @return Collection<int|string, Collection<int, MenuItem>> */
    public function menu(Outlet $outlet): Collection
    {
        return MenuItem::query()
            ->whereHas('category', fn ($q) => $q->where('outlet_id', $outlet->id)->where('is_active', true))
            ->where('is_available', true)
            ->where('is_sold_out', false) // sold-out items are hidden from the public menu (§7)
            ->with('category', 'variants', 'modifierGroups.modifiers')
            ->get()
            ->groupBy(fn (MenuItem $item) => $item->category->name);
    }

    public function ensureToken(Outlet $outlet): string
    {
        if (empty($outlet->menu_token)) {
            $outlet->update(['menu_token' => Str::random(32)]);
        }

        return $outlet->menu_token;
    }
}
