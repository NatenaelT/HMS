<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Inventory\Models\InventoryItem;
use App\Domain\Inventory\Models\StockLocation;
use App\Domain\Inventory\Models\StockMovement;
use App\Domain\Inventory\Services\StockService;
use App\Domain\Tenancy\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ProvisionsTenants;
use Tests\TestCase;

/**
 * AT-01 / NFR-01 — inventory items and movements are tenant-isolated; a foreign
 * item id is invisible and its ledger is not visible to another tenant.
 */
class InventoryIsolationTest extends TestCase
{
    use ProvisionsTenants, RefreshDatabase;

    private function stocked(string $slug): Tenant
    {
        $tenant = $this->makeTenant($slug);
        $this->withinTenant($tenant, function () use ($tenant, $slug) {
            $loc = StockLocation::create(['tenant_id' => $tenant->id, 'name' => $slug.' store']);
            $item = InventoryItem::create(['tenant_id' => $tenant->id, 'name' => $slug.' item', 'base_unit' => 'g']);
            app(StockService::class)->record($item, $loc, 'opening', 100, 'open:'.$slug);
        });

        return $tenant;
    }

    public function test_items_and_movements_are_scoped(): void
    {
        $a = $this->stocked('inv_a');
        $b = $this->stocked('inv_b');

        $foreignId = $this->withinTenant($a, fn () => InventoryItem::query()->firstOrFail()->id);

        $this->withinTenant($b, function () use ($foreignId) {
            $this->assertSame(1, InventoryItem::query()->count());
            $this->assertSame(1, StockMovement::query()->count());
            $this->assertNull(InventoryItem::query()->find($foreignId));
        });
    }
}
