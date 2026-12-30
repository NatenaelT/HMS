<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Commercial\Exceptions\FeatureNotEntitledException;
use App\Domain\Commercial\QuotaService;
use App\Domain\Hr\Models\Employee;
use App\Domain\Maintenance\Exceptions\MaintenanceException;
use App\Domain\Maintenance\Models\MaintenanceAsset;
use App\Domain\Maintenance\Models\WorkOrder;
use App\Domain\Maintenance\Services\MaintenanceService;
use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\ProvisionsTenants;
use Tests\TestCase;

/**
 * Engineering & Maintenance module (registry `engineering_maintenance`): asset
 * register + work-order lifecycle + preventive scheduling. Confirms the lifecycle
 * is enforced, preventive generation is idempotent, the console is gated on the
 * `maintenance` entitlement, and — the first rule — the new tenant-owned tables
 * are never visible or writable across tenants.
 */
class MaintenanceWorkOrderTest extends TestCase
{
    use ProvisionsTenants, RefreshDatabase;

    private function service(): MaintenanceService
    {
        return app(MaintenanceService::class);
    }

    public function test_work_order_gets_sequential_reference_and_follows_lifecycle(): void
    {
        $tenant = $this->makeTenant('maint_a');

        $this->withinTenant($tenant, function () {
            $svc = $this->service();

            $first = $svc->raiseWorkOrder(['title' => 'Leaking tap', 'priority' => 'high', 'category' => 'plumbing']);
            $second = $svc->raiseWorkOrder(['title' => 'Flicker light', 'category' => 'electrical']);

            $this->assertSame('WO-00001', $first->reference);
            $this->assertSame('WO-00002', $second->reference);
            $this->assertSame('open', $first->status);

            // Valid path: open -> in_progress -> resolved -> closed.
            $svc->transition($first, 'in_progress');
            $svc->transition($first, 'resolved', ['resolution' => 'Replaced washer', 'cost_minor' => 25000]);
            $first->refresh();
            $this->assertSame('resolved', $first->status);
            $this->assertNotNull($first->resolved_at);
            $this->assertSame(25000, $first->cost_minor);

            $svc->transition($first, 'closed');
            $first->refresh();
            $this->assertSame('closed', $first->status);
            $this->assertNotNull($first->closed_at);
        });
    }

    public function test_invalid_transition_is_rejected(): void
    {
        $tenant = $this->makeTenant('maint_b');

        $this->withinTenant($tenant, function () {
            $svc = $this->service();
            $order = $svc->raiseWorkOrder(['title' => 'Broken door']);

            // open -> closed is not a legal jump.
            $this->expectException(MaintenanceException::class);
            $svc->transition($order, 'closed');
        });
    }

    public function test_assigning_an_employee_moves_open_order_to_assigned(): void
    {
        $tenant = $this->makeTenant('maint_c');

        $this->withinTenant($tenant, function () use ($tenant) {
            $employee = Employee::create(['tenant_id' => $tenant->id, 'name' => 'Tesfa']);
            $order = $this->service()->raiseWorkOrder(['title' => 'AC service']);

            $this->service()->assign($order, $employee);
            $order->refresh();

            $this->assertSame('assigned', $order->status);
            $this->assertSame($employee->id, $order->assigned_to);
        });
    }

    public function test_preventive_generation_is_idempotent_and_advances_schedule(): void
    {
        $tenant = $this->makeTenant('maint_d');

        $this->withinTenant($tenant, function () {
            $svc = $this->service();
            $svc->registerAsset([
                'name' => 'Generator', 'category' => 'equipment',
                'service_interval_days' => 30, 'last_serviced_on' => Carbon::parse('2026-11-01')->toDateString(),
            ]);

            $asOf = Carbon::parse('2026-12-15');

            $created = $svc->generateDuePreventiveOrders($asOf);
            $again = $svc->generateDuePreventiveOrders($asOf);

            $this->assertSame(1, $created);
            $this->assertSame(0, $again, 'A repeated run must not duplicate preventive orders.');
            $this->assertSame(1, WorkOrder::query()->where('category', 'preventive')->count());

            // The asset's schedule advanced one interval past the original due date.
            $asset = MaintenanceAsset::query()->firstOrFail();
            $this->assertSame('2026-12-31', $asset->next_service_on->toDateString());
        });
    }

    public function test_maintenance_tables_are_invisible_across_tenants(): void
    {
        $tenantA = $this->makeTenant('maint_owner');
        $assetId = null;
        $orderId = null;

        $this->withinTenant($tenantA, function () use (&$assetId, &$orderId) {
            $asset = $this->service()->registerAsset(['name' => 'Secret boiler']);
            $order = $this->service()->raiseWorkOrder(['title' => 'Secret job', 'asset_id' => $asset->id]);
            $assetId = $asset->id;
            $orderId = $order->id;
        });

        $tenantB = $this->makeTenant('maint_rival');

        $this->withinTenant($tenantB, function () use ($assetId, $orderId) {
            $this->assertNull(MaintenanceAsset::query()->find($assetId));
            $this->assertNull(WorkOrder::query()->find($orderId));
            $this->assertSame(0, WorkOrder::query()->count());

            // A cross-tenant asset id supplied to raise() must resolve to null,
            // never attach another tenant's asset.
            $order = $this->service()->raiseWorkOrder(['title' => 'Rival job', 'asset_id' => $assetId]);
            $this->assertNull($order->asset_id);
        });

        // Only the explicit escape hatch sees across tenants.
        $this->assertNotNull(MaintenanceAsset::acrossTenants()->find($assetId));
    }

    public function test_entitled_tenant_can_open_the_maintenance_console(): void
    {
        $this->seed(DatabaseSeeder::class);

        // addisgrand (hotel_pro) is entitled to maintenance; its owner can see it.
        $owner = User::where('email', 'owner@addisgrand.test')->firstOrFail();
        $this->actingAs($owner)
            ->get('http://addisgrand.betanor.et/maintenance')
            ->assertOk()
            ->assertSee('Engineering');
    }

    public function test_console_is_gated_on_the_maintenance_entitlement(): void
    {
        $this->seed(DatabaseSeeder::class);

        // lalibelacafe is on restaurant_lite, whose plan excludes maintenance:
        // the quota gate refuses before any work-order data is exposed.
        $tenant = Tenant::where('slug', 'lalibelacafe')->firstOrFail();
        $quota = app(QuotaService::class);

        $this->assertFalse($quota->isFeatureEnabled($tenant, 'maintenance'));

        $this->expectException(FeatureNotEntitledException::class);
        $quota->requireFeature($tenant, 'maintenance');
    }
}
