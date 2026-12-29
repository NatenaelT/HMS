<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Services;

use App\Domain\Inventory\Exceptions\NegativeStockException;
use App\Domain\Inventory\Models\InventoryItem;
use App\Domain\Inventory\Models\StockLocation;
use App\Domain\Inventory\Models\StockMovement;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * The stock ledger (INV-02/03/06). On-hand is always the sum of signed movements
 * — never a stored quantity. Every movement is idempotent on source_key, links
 * an actor, and (for issues) respects the item's negative-stock policy. Receipts
 * roll the item's cost (average or last).
 */
class StockService
{
    public function onHand(int $itemId, int $locationId): int
    {
        return (int) StockMovement::query()
            ->where('inventory_item_id', $itemId)
            ->where('stock_location_id', $locationId)
            ->sum('quantity_base');
    }

    /**
     * Post one signed movement. Idempotent: a repeat of source_key returns the
     * existing movement and changes nothing.
     */
    public function record(
        InventoryItem $item,
        StockLocation $location,
        string $type,
        int $quantityBase,
        string $sourceKey,
        ?int $unitCostMinor = null,
        ?string $reference = null,
        bool $force = false,
    ): StockMovement {
        return DB::transaction(function () use ($item, $location, $type, $quantityBase, $sourceKey, $unitCostMinor, $reference, $force) {
            $existing = StockMovement::query()->where('source_key', $sourceKey)->first();
            if ($existing) {
                return $existing;
            }

            if ($quantityBase < 0 && ! $force && ! $item->allow_negative) {
                $after = $this->onHand($item->id, $location->id) + $quantityBase;
                if ($after < 0) {
                    throw new NegativeStockException("Issuing {$item->name} would drive {$location->name} below zero.");
                }
            }

            $movement = StockMovement::create([
                'inventory_item_id' => $item->id,
                'stock_location_id' => $location->id,
                'type' => $type,
                'quantity_base' => $quantityBase,
                'unit_cost_minor' => $unitCostMinor,
                'reference' => $reference,
                'source_key' => $sourceKey,
                'actor_id' => Auth::id(),
                'occurred_at' => now(),
            ]);

            if ($quantityBase > 0 && $unitCostMinor !== null) {
                $this->rollCost($item, $quantityBase, $unitCostMinor);
            }

            return $movement;
        });
    }

    /** Move stock between two locations as a paired out/in movement (INV-04). */
    public function transfer(InventoryItem $item, StockLocation $from, StockLocation $to, int $quantityBase, string $sourceKey, ?string $reference = null): void
    {
        if ($quantityBase <= 0) {
            throw new NegativeStockException('Transfer quantity must be positive.');
        }

        DB::transaction(function () use ($item, $from, $to, $quantityBase, $sourceKey, $reference) {
            $this->record($item, $from, 'transfer_out', -$quantityBase, "{$sourceKey}:out", $item->last_cost_minor, $reference);
            $this->record($item, $to, 'transfer_in', $quantityBase, "{$sourceKey}:in", $item->last_cost_minor, $reference);
        });
    }

    public function valuationMinor(int $itemId, int $locationId): int
    {
        $item = InventoryItem::query()->findOrFail($itemId);

        return $this->onHand($itemId, $locationId) * (int) $item->last_cost_minor;
    }

    public function isLow(InventoryItem $item, int $locationId): bool
    {
        return $this->onHand($item->id, $locationId) <= (int) $item->min_qty_base;
    }

    private function rollCost(InventoryItem $item, int $receivedQty, int $unitCostMinor): void
    {
        if ($item->cost_method === 'last') {
            $item->update(['last_cost_minor' => $unitCostMinor]);

            return;
        }

        // Weighted average over total on-hand across locations.
        $onHand = (int) StockMovement::query()->where('inventory_item_id', $item->id)->sum('quantity_base');
        $priorQty = max(0, $onHand - $receivedQty);
        $priorValue = $priorQty * (int) $item->last_cost_minor;
        $newValue = $priorValue + $receivedQty * $unitCostMinor;
        $newQty = $priorQty + $receivedQty;

        $item->update(['last_cost_minor' => $newQty > 0 ? intdiv($newValue, $newQty) : $unitCostMinor]);
    }
}
