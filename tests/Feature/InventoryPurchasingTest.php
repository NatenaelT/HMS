<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Inventory\Exceptions\InventoryException;
use App\Domain\Inventory\Exceptions\NegativeStockException;
use App\Domain\Inventory\Models\InventoryItem;
use App\Domain\Inventory\Models\StockLocation;
use App\Domain\Inventory\Models\StockMovement;
use App\Domain\Inventory\Models\Supplier;
use App\Domain\Inventory\Services\PurchasingService;
use App\Domain\Inventory\Services\StockCountService;
use App\Domain\Inventory\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\ProvisionsTenants;
use Tests\TestCase;

/**
 * AT-07 — receive a PO (partial, never over), transfer stock, count and approve
 * variance. The signed ledger reconciles to on-hand and approvals post once.
 */
class InventoryPurchasingTest extends TestCase
{
    use ProvisionsTenants, RefreshDatabase;

    public function test_po_receipt_transfer_and_count_variance(): void
    {
        $tenant = $this->makeTenant('kitchen_co');

        $this->withinTenant($tenant, function () use ($tenant) {
            $main = StockLocation::create(['tenant_id' => $tenant->id, 'name' => 'Main store', 'is_default' => true]);
            $bar = StockLocation::create(['tenant_id' => $tenant->id, 'name' => 'Bar store']);
            $item = InventoryItem::create(['tenant_id' => $tenant->id, 'name' => 'Sugar', 'base_unit' => 'g', 'purchase_unit' => 'kg', 'purchase_to_base_factor' => 1000]);
            $supplier = Supplier::create(['tenant_id' => $tenant->id, 'name' => 'Acme Foods']);

            $purchasing = app(PurchasingService::class);
            $stock = app(StockService::class);

            // PO for 10 kg (10000 g) at 0.05 birr/g.
            $po = $purchasing->createOrder($supplier, $main, [
                ['item' => $item, 'qty' => 10000, 'cost' => 5],
            ]);
            $lineId = $po->lines()->first()->id;

            // Partial receipt of 6000 g.
            $purchasing->receive($po, [$lineId => 6000], 'delivery-1');
            $po->refresh();
            $this->assertSame('partially_received', $po->status);
            $this->assertSame(6000, $stock->onHand($item->id, $main->id));

            // Over-receipt beyond remaining 4000 is rejected.
            try {
                $purchasing->receive($po, [$lineId => 5000], 'delivery-2');
                $this->fail('Over-receipt should be rejected.');
            } catch (InventoryException) {
                // expected
            }

            // Receive the remaining 4000 → fully received.
            $purchasing->receive($po, [$lineId => 4000], 'delivery-2');
            $po->refresh();
            $this->assertSame('received', $po->status);
            $this->assertSame(10000, $stock->onHand($item->id, $main->id));

            // Transfer 2500 g to the bar.
            $stock->transfer($item, $main, $bar, 2500, "xfer:{$item->id}:1");
            $this->assertSame(7500, $stock->onHand($item->id, $main->id));
            $this->assertSame(2500, $stock->onHand($item->id, $bar->id));

            // Physical count of the main store finds 7400 g (100 g shrink).
            $counts = app(StockCountService::class);
            $count = $counts->open($main, Carbon::today());
            $counts->countItem($count, $item, 7400);

            // Unapproved count does not alter stock.
            $this->assertSame(7500, $stock->onHand($item->id, $main->id));

            $counts->approve($count);
            $this->assertSame(7400, $stock->onHand($item->id, $main->id));
            $line = $count->lines()->first();
            $this->assertSame(-100, $line->variance_qty_base);

            // Approving again posts nothing new.
            $before = StockMovement::where('inventory_item_id', $item->id)->count();
            $counts->approve($count->refresh());
            $this->assertSame($before, StockMovement::where('inventory_item_id', $item->id)->count());

            // Ledger reconciles to on-hand across locations.
            $ledger = (int) StockMovement::where('inventory_item_id', $item->id)->sum('quantity_base');
            $this->assertSame($stock->onHand($item->id, $main->id) + $stock->onHand($item->id, $bar->id), $ledger);
        });
    }

    public function test_negative_issue_is_blocked_by_default(): void
    {
        $tenant = $this->makeTenant('kitchen_co2');

        $this->withinTenant($tenant, function () use ($tenant) {
            $loc = StockLocation::create(['tenant_id' => $tenant->id, 'name' => 'Store']);
            $item = InventoryItem::create(['tenant_id' => $tenant->id, 'name' => 'Flour', 'base_unit' => 'g']);
            $stock = app(StockService::class);
            $stock->record($item, $loc, 'opening', 500, 'open:flour');

            $this->expectException(NegativeStockException::class);
            $stock->record($item, $loc, 'consumption', -600, 'issue:flour');
        });
    }
}
