<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Services;

use App\Domain\Inventory\Exceptions\InventoryException;
use App\Domain\Inventory\Models\InventoryItem;
use App\Domain\Inventory\Models\PurchaseOrder;
use App\Domain\Inventory\Models\PurchaseOrderLine;
use App\Domain\Inventory\Models\StockLocation;
use App\Domain\Inventory\Models\Supplier;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Light procurement (PRC-03/04, INV-04). A PO is received in one or more
 * deliveries; a line can never receive more than its remaining quantity. Each
 * receipt posts matching goods_receipt movements once (idempotent per receipt).
 */
class PurchasingService
{
    public function __construct(private readonly StockService $stock) {}

    /** @param array<int, array{item: InventoryItem, qty: int, cost: int}> $lines */
    public function createOrder(Supplier $supplier, StockLocation $location, array $lines, string $notes = ''): PurchaseOrder
    {
        return DB::transaction(function () use ($supplier, $location, $lines, $notes) {
            $po = PurchaseOrder::create([
                'supplier_id' => $supplier->id,
                'stock_location_id' => $location->id,
                'number' => 'PO-'.now()->format('ymd').'-'.Str::upper(Str::random(4)),
                'status' => 'approved', // simple flow: created already approved
                'notes' => $notes,
            ]);

            foreach ($lines as $line) {
                $po->lines()->create([
                    'inventory_item_id' => $line['item']->id,
                    'ordered_qty_base' => $line['qty'],
                    'unit_cost_minor' => $line['cost'],
                ]);
            }

            return $po->refresh();
        });
    }

    /**
     * Receive quantities against PO lines. $receipts maps line id => qty (base).
     * Over-receipt beyond the remaining quantity is rejected (PRC-03). The
     * receiptKey makes the whole delivery idempotent.
     */
    public function receive(PurchaseOrder $po, array $receipts, string $receiptKey): PurchaseOrder
    {
        if (! $po->isReceivable()) {
            throw new InventoryException("PO {$po->number} is {$po->status} and cannot receive goods.");
        }

        return DB::transaction(function () use ($po, $receipts, $receiptKey) {
            $location = StockLocation::query()->findOrFail($po->stock_location_id);

            foreach ($receipts as $lineId => $qty) {
                $qty = (int) $qty;
                if ($qty <= 0) {
                    continue;
                }

                /** @var PurchaseOrderLine $line */
                $line = $po->lines()->with('item')->findOrFail($lineId);

                if ($qty > $line->remainingBase()) {
                    throw new InventoryException("Receipt of {$qty} exceeds remaining {$line->remainingBase()} for {$line->item->name}.");
                }

                $this->stock->record(
                    $line->item, $location, 'goods_receipt', $qty,
                    "grn:{$po->tenant_id}:{$po->id}:{$line->id}:{$receiptKey}",
                    $line->unit_cost_minor, "PO {$po->number}",
                );

                $line->increment('received_qty_base', $qty);
            }

            $this->refreshStatus($po);

            return $po->refresh();
        });
    }

    private function refreshStatus(PurchaseOrder $po): void
    {
        $lines = $po->lines()->get();
        $fully = $lines->every(fn (PurchaseOrderLine $l) => $l->received_qty_base >= $l->ordered_qty_base);
        $any = $lines->contains(fn (PurchaseOrderLine $l) => $l->received_qty_base > 0);

        $po->update(['status' => $fully ? 'received' : ($any ? 'partially_received' : $po->status)]);
    }
}
