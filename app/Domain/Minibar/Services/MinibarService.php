<?php

declare(strict_types=1);

namespace App\Domain\Minibar\Services;

use App\Domain\Access\Audit;
use App\Domain\Minibar\Exceptions\MinibarException;
use App\Domain\Minibar\Models\MinibarConsumption;
use App\Domain\Minibar\Models\MinibarItem;

/**
 * Minibar domain service. Runs inside the active tenant context. The unit price
 * is snapshot from the catalogue at posting time (not supplied by the browser),
 * and the total is computed server-side. Every mutation is audited.
 */
class MinibarService
{
    /** @param array<string, mixed> $data */
    public function createItem(array $data): MinibarItem
    {
        $item = MinibarItem::create([
            'name' => $data['name'],
            'sku' => $data['sku'] ?? null,
            'category' => $data['category'] ?? 'beverage',
            'price_minor' => (int) ($data['price_minor'] ?? 0),
            'par_level' => (int) ($data['par_level'] ?? 0),
            'active' => (bool) ($data['active'] ?? true),
        ]);

        Audit::record('minibar.item.created', $item->tenant_id, 'minibar_item', (string) $item->id, null, [
            'name' => $item->name,
        ]);

        return $item;
    }

    /**
     * Post a consumption. The price is taken from the catalogue item, so a
     * browser cannot dictate the amount charged.
     */
    public function postConsumption(MinibarItem $item, string $location, int $quantity, array $opts = []): MinibarConsumption
    {
        if ($quantity < 1) {
            throw new MinibarException('Consumption quantity must be at least 1.');
        }

        $unit = (int) $item->price_minor;
        $consumption = MinibarConsumption::create([
            'minibar_item_id' => $item->id,
            'location' => $location,
            'quantity' => $quantity,
            'unit_price_minor' => $unit,
            'total_minor' => $unit * $quantity,
            'status' => 'pending',
            'charge_to_folio' => (bool) ($opts['charge_to_folio'] ?? true),
            'posted_by' => $opts['posted_by'] ?? null,
            'consumed_at' => $opts['consumed_at'] ?? now(),
        ]);

        Audit::record('minibar.consumption.posted', $consumption->tenant_id, 'minibar_consumption', (string) $consumption->id, null, [
            'item' => $item->name,
            'quantity' => $quantity,
            'total_minor' => $consumption->total_minor,
        ]);

        return $consumption;
    }

    /** Mark a pending consumption as charged (posted to the folio/bill). */
    public function markCharged(MinibarConsumption $consumption): MinibarConsumption
    {
        $this->guardPending($consumption);
        $consumption->status = 'charged';
        $consumption->save();

        Audit::record('minibar.consumption.charged', $consumption->tenant_id, 'minibar_consumption', (string) $consumption->id);

        return $consumption;
    }

    /** Void a pending consumption (mis-post). */
    public function void(MinibarConsumption $consumption): MinibarConsumption
    {
        $this->guardPending($consumption);
        $consumption->status = 'voided';
        $consumption->save();

        Audit::record('minibar.consumption.voided', $consumption->tenant_id, 'minibar_consumption', (string) $consumption->id);

        return $consumption;
    }

    private function guardPending(MinibarConsumption $consumption): void
    {
        if (! $consumption->isPending()) {
            throw new MinibarException("Consumption is already {$consumption->status}.");
        }
    }
}
