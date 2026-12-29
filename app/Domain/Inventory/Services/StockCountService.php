<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Services;

use App\Domain\Inventory\Exceptions\InventoryException;
use App\Domain\Inventory\Models\InventoryItem;
use App\Domain\Inventory\Models\StockCount;
use App\Domain\Inventory\Models\StockLocation;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Physical stock counts with variance approval (INV-05). An open count never
 * alters stock; approval snapshots system on-hand, computes variance and posts a
 * single count_adjustment movement per line. Approving twice posts nothing new
 * (idempotent movement source_key).
 */
class StockCountService
{
    public function __construct(private readonly StockService $stock) {}

    public function open(StockLocation $location, Carbon $effectiveDate, bool $blind = true): StockCount
    {
        return StockCount::create([
            'stock_location_id' => $location->id,
            'status' => 'open',
            'effective_date' => $effectiveDate->toDateString(),
            'blind' => $blind,
        ]);
    }

    public function countItem(StockCount $count, InventoryItem $item, int $countedBase): void
    {
        if ($count->isApproved()) {
            throw new InventoryException('Cannot edit an approved count.');
        }

        $count->lines()->updateOrCreate(
            ['inventory_item_id' => $item->id],
            ['counted_qty_base' => $countedBase],
        );
    }

    /** Approve: snapshot system qty, compute variance and post adjustments once. */
    public function approve(StockCount $count): StockCount
    {
        if ($count->isApproved()) {
            return $count; // idempotent
        }

        return DB::transaction(function () use ($count) {
            $location = StockLocation::query()->findOrFail($count->stock_location_id);

            foreach ($count->lines()->with([])->get() as $line) {
                $item = InventoryItem::query()->findOrFail($line->inventory_item_id);
                $system = $this->stock->onHand($item->id, $location->id);
                $variance = $line->counted_qty_base - $system;

                $line->update(['system_qty_base' => $system, 'variance_qty_base' => $variance]);

                if ($variance !== 0) {
                    $this->stock->record(
                        $item, $location, 'count_adjustment', $variance,
                        "count:{$count->tenant_id}:{$count->id}:{$line->id}",
                        $item->last_cost_minor, "Stock count #{$count->id}",
                        force: true, // an approved reconciliation may correct in either direction
                    );
                }
            }

            $count->update(['status' => 'approved', 'approved_by' => Auth::id(), 'approved_at' => now()]);

            return $count->refresh();
        });
    }
}
