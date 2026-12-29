<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Tenancy\Models\Outlet;
use App\Domain\Tenancy\Models\Property;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\Concerns\ProvisionsTenants;
use Tests\TestCase;

/**
 * AT-01 / AT-26 / NFR-01 — two tenants cannot reach each other's records, and a
 * missing tenant context fails closed (never silently cross-tenant).
 */
class TenantIsolationTest extends TestCase
{
    use ProvisionsTenants, RefreshDatabase;

    public function test_queries_are_scoped_to_the_active_tenant(): void
    {
        $a = $this->makeTenant('alpha');
        $b = $this->makeTenant('beta');

        $outletA = $this->withinTenant($a, fn () => Outlet::create(['name' => 'A Grill', 'type' => 'restaurant']));
        $outletB = $this->withinTenant($b, fn () => Outlet::create(['name' => 'B Bar', 'type' => 'bar']));

        // Within A's context, only A's rows are visible and B's id resolves to null.
        $this->withinTenant($a, function () use ($outletA, $outletB) {
            $this->assertEquals([$outletA->id], Outlet::query()->pluck('id')->all());
            $this->assertNull(Outlet::find($outletB->id));
        });
    }

    public function test_writing_a_row_for_another_tenant_is_refused(): void
    {
        $a = $this->makeTenant('alpha');
        $b = $this->makeTenant('beta');

        $this->expectException(RuntimeException::class);

        $this->withinTenant($a, function () use ($b) {
            Outlet::create(['tenant_id' => $b->id, 'name' => 'Cross-tenant', 'type' => 'bar']);
        });
    }

    public function test_querying_without_a_tenant_context_fails_closed(): void
    {
        $this->makeTenant('alpha');

        app(TenantContext::class)->clear();

        $this->expectException(RuntimeException::class);
        Outlet::query()->get();
    }

    public function test_composite_foreign_key_blocks_cross_tenant_parent(): void
    {
        $a = $this->makeTenant('alpha');
        $b = $this->makeTenant('beta');

        $propertyB = $this->withinTenant($b, fn () => Property::create(['name' => 'B Hotel']));

        // Force a cross-tenant parent reference past the app layer: the DB-level
        // composite FK (tenant_id, property_id)->properties must reject it.
        $this->expectException(QueryException::class);

        DB::table('outlets')->insert([
            'tenant_id' => $a->id,
            'property_id' => $propertyB->id, // belongs to tenant B
            'name' => 'Bad',
            'type' => 'restaurant',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
