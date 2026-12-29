<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Domain\Access\AccessManager;
use App\Domain\Commercial\QuotaService;
use App\Domain\Inventory\Exceptions\InventoryException;
use App\Domain\Inventory\Models\InventoryItem;
use App\Domain\Inventory\Models\PurchaseOrder;
use App\Domain\Inventory\Models\StockCount;
use App\Domain\Inventory\Models\StockLocation;
use App\Domain\Inventory\Models\Supplier;
use App\Domain\Inventory\Services\PurchasingService;
use App\Domain\Inventory\Services\StockCountService;
use App\Domain\Inventory\Services\StockService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Inventory & stores (INV, PRC). Read-focused stock cards plus the key actions
 * (receive a PO, approve a count). Feature-gated on the 'inventory' entitlement
 * and permission-checked per action; tenant comes from the host.
 */
class InventoryController
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly AccessManager $access,
        private readonly QuotaService $quota,
        private readonly StockService $stock,
        private readonly PurchasingService $purchasing,
        private readonly StockCountService $counts,
    ) {}

    public function index(): View
    {
        $this->gate('inventory.view');

        $locations = StockLocation::query()->orderBy('name')->get();
        $items = InventoryItem::query()->where('is_active', true)->orderBy('name')->get();

        $cards = [];
        foreach ($items as $item) {
            $byLocation = [];
            $total = 0;
            foreach ($locations as $location) {
                $onHand = $this->stock->onHand($item->id, $location->id);
                $byLocation[$location->id] = $onHand;
                $total += $onHand;
            }
            $cards[] = ['item' => $item, 'byLocation' => $byLocation, 'total' => $total, 'low' => $total <= (int) $item->min_qty_base];
        }

        return view('tenant.inventory', [
            'tenant' => $this->context->tenant(),
            'locations' => $locations,
            'cards' => $cards,
            'purchaseOrders' => PurchaseOrder::query()->with('lines.item', 'supplier')->latest()->take(10)->get(),
            'openCounts' => StockCount::query()->where('status', 'open')->with('lines')->get(),
            'suppliers' => Supplier::query()->where('is_active', true)->get(),
        ]);
    }

    public function receive(Request $request, PurchaseOrder $purchaseOrder): RedirectResponse
    {
        $this->gate('purchasing.receive');

        $data = $request->validate([
            'receipts' => ['required', 'array'],
            'receipts.*' => ['nullable', 'integer', 'min:0'],
            'receipt_key' => ['nullable', 'string', 'max:60'],
        ]);

        try {
            $this->purchasing->receive(
                $purchaseOrder,
                array_filter($data['receipts'], fn ($q) => (int) $q > 0),
                $data['receipt_key'] ?: 'grn-'.now()->timestamp,
            );
        } catch (InventoryException $e) {
            return back()->withErrors(['inventory' => $e->getMessage()]);
        }

        return back()->with('status', "Goods received against {$purchaseOrder->number}.");
    }

    public function openCount(Request $request): RedirectResponse
    {
        $this->gate('inventory.count');
        $location = StockLocation::findOrFail($request->integer('stock_location_id'));
        $count = $this->counts->open($location, Carbon::today());

        return back()->with('status', "Opened stock count #{$count->id} for {$location->name}.");
    }

    public function approveCount(Request $request, StockCount $stockCount): RedirectResponse
    {
        $this->gate('inventory.count.approve');

        $lines = $request->validate(['counted' => ['nullable', 'array'], 'counted.*' => ['nullable', 'integer']])['counted'] ?? [];
        foreach ($lines as $itemId => $qty) {
            $this->counts->countItem($stockCount, InventoryItem::findOrFail((int) $itemId), (int) $qty);
        }

        $this->counts->approve($stockCount);

        return back()->with('status', "Count #{$stockCount->id} approved; variance posted.");
    }

    private function gate(string $permission): void
    {
        $tenant = $this->context->tenant();
        $this->quota->requireFeature($tenant, 'inventory');
        abort_unless($this->access->tenantAllows(Auth::user(), $tenant, $permission), 403);
    }
}
