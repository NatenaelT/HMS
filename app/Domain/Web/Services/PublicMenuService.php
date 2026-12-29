<?php

declare(strict_types=1);

namespace App\Domain\Web\Services;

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

    /** @return Collection<int|string, Collection<int, MenuItem>> */
    public function menu(Outlet $outlet): Collection
    {
        return MenuItem::query()
            ->whereHas('category', fn ($q) => $q->where('outlet_id', $outlet->id)->where('is_active', true))
            ->where('is_available', true)
            ->with('category', 'variants')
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
