<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Listeners;

use App\Domain\Commercial\QuotaService;
use App\Domain\Inventory\Models\StockLocation;
use App\Domain\Inventory\Services\RecipeService;
use App\Domain\Restaurant\Events\OrderPaid;
use App\Domain\Tenancy\Models\Tenant;

/**
 * On OrderPaid, deplete recipe ingredients from the outlet's stock location —
 * only when the tenant has the 'inventory' entitlement. Resolves the location
 * nearest the outlet (its own, else a default/any for the tenant). No-op when
 * inventory is off or no location exists, so the POS never breaks on it.
 */
class DepleteStockForOrder
{
    public function __construct(
        private readonly RecipeService $recipes,
        private readonly QuotaService $quota,
    ) {}

    public function handle(OrderPaid $event): void
    {
        $order = $event->order;
        $tenant = Tenant::query()->find($order->tenant_id);
        if ($tenant === null || ! $this->quota->isFeatureEnabled($tenant, 'inventory')) {
            return;
        }

        $location = StockLocation::query()
            ->where('outlet_id', $order->outlet_id)
            ->orderByDesc('is_default')
            ->first()
            ?? StockLocation::query()->orderByDesc('is_default')->first();

        if ($location !== null) {
            $this->recipes->depleteForOrder($order, $location);
        }
    }
}
