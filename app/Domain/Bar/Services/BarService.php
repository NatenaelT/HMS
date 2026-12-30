<?php

declare(strict_types=1);

namespace App\Domain\Bar\Services;

use App\Domain\Access\Audit;
use App\Domain\Bar\Exceptions\BarException;
use App\Domain\Bar\Models\BarTab;
use App\Domain\Bar\Models\BarTabItem;
use App\Domain\Restaurant\Models\MenuItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Bar-management domain service. Runs inside the active tenant context; never
 * accepts a browser-supplied tenant id or total. Line prices are snapshotted
 * and the tab total is recomputed server-side. Every mutation is audited.
 */
class BarService
{
    /** @param array<string, mixed> $data */
    public function openTab(array $data): BarTab
    {
        if (empty($data['name'])) {
            throw new BarException('A tab name is required.');
        }

        $tab = BarTab::create([
            'reference' => $this->nextReference(),
            'name' => $data['name'],
            'dining_table_id' => $data['dining_table_id'] ?? null,
            'status' => 'open',
            'notes' => $data['notes'] ?? null,
            'opened_at' => now(),
        ]);

        Audit::record('bar.tab.opened', $tab->tenant_id, 'bar_tab', (string) $tab->id, null, [
            'reference' => $tab->reference, 'name' => $tab->name,
        ]);

        return $tab;
    }

    /** @param array<string, mixed> $item */
    public function addItem(BarTab $tab, array $item, bool $recalculate = true): BarTabItem
    {
        if (! $tab->isOpen()) {
            throw new BarException("Bar tab {$tab->reference} is {$tab->status} and cannot be changed.");
        }

        $qty = max(1, (int) ($item['quantity'] ?? 1));
        $menuItem = null;
        if (! empty($item['menu_item_id'])) {
            $menuItem = MenuItem::query()->find($item['menu_item_id']); // tenant-scoped
            if ($menuItem === null) {
                throw new BarException('Menu item not found in this tenant.');
            }
        }

        $unit = $menuItem !== null
            ? (int) $menuItem->base_price_minor
            : max(0, (int) ($item['unit_price_minor'] ?? 0));
        $description = $item['description'] ?? $menuItem?->name ?? 'Item';

        $line = $tab->items()->create([
            'menu_item_id' => $menuItem?->id,
            'description' => $description,
            'quantity' => $qty,
            'unit_price_minor' => $unit,
            'line_total_minor' => $qty * $unit,
        ]);

        if ($recalculate) {
            $this->recalculate($tab);
        }

        return $line;
    }

    public function settle(BarTab $tab): BarTab
    {
        if (! $tab->isOpen()) {
            throw new BarException("Bar tab {$tab->reference} is already {$tab->status}.");
        }
        $this->recalculate($tab);
        $tab->update(['status' => 'settled', 'settled_at' => now()]);

        Audit::record('bar.tab.settled', $tab->tenant_id, 'bar_tab', (string) $tab->id, null, [
            'total_minor' => $tab->total_minor,
        ]);

        return $tab;
    }

    public function void(BarTab $tab): BarTab
    {
        if (! $tab->isOpen()) {
            throw new BarException("Bar tab {$tab->reference} is already {$tab->status}.");
        }
        $tab->update(['status' => 'void']);
        Audit::record('bar.tab.void', $tab->tenant_id, 'bar_tab', (string) $tab->id, null, []);

        return $tab;
    }

    public function recalculate(BarTab $tab): void
    {
        $tab->total_minor = (int) $tab->items()->sum('line_total_minor');
        $tab->save();
    }

    private function nextReference(): string
    {
        return DB::transaction(function () {
            $last = BarTab::query()->lockForUpdate()->orderByDesc('id')->value('reference');
            $n = ($last !== null && Str::startsWith($last, 'BT-')) ? (int) Str::after($last, 'BT-') : 0;

            return 'BT-'.str_pad((string) ($n + 1), 5, '0', STR_PAD_LEFT);
        });
    }
}
