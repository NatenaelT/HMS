<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Tenancy\BusinessConfigService;
use App\Domain\Tenancy\Models\Building;
use App\Domain\Tenancy\Models\Property;
use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ProvisionsTenants;
use Tests\TestCase;

/**
 * Business configuration structure (brief §18, §26): properties → buildings →
 * floors and outlets → stations, all tenant-owned. Confirms CRUD, composite-FK
 * parenting and — the first rule — that the new tables (buildings, floors) are
 * never visible or writable across tenants.
 */
class BusinessConfigTest extends TestCase
{
    use ProvisionsTenants, RefreshDatabase;

    private BusinessConfigService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->service = app(BusinessConfigService::class);
    }

    private function tenantA(): Tenant
    {
        return Tenant::where('slug', 'addisgrand')->firstOrFail();
    }

    public function test_building_and_floor_can_be_created_under_a_property(): void
    {
        $tenant = $this->tenantA();
        $property = $this->withinTenant($tenant, fn () => Property::query()->firstOrFail());

        $building = $this->service->create($tenant, 'building', [
            'property_id' => $property->id, 'name' => 'North Wing', 'code' => 'NW', 'status' => 'active',
        ]);
        $floor = $this->service->create($tenant, 'floor', [
            'building_id' => $building->id, 'name' => 'Ground', 'level' => 0, 'status' => 'active',
        ]);

        $this->assertDatabaseHas('buildings', ['id' => $building->id, 'tenant_id' => $tenant->id, 'name' => 'North Wing']);
        $this->assertDatabaseHas('floors', ['id' => $floor->id, 'tenant_id' => $tenant->id, 'building_id' => $building->id]);
    }

    public function test_update_and_delete_cascade_floors_with_building(): void
    {
        $tenant = $this->tenantA();
        $property = $this->withinTenant($tenant, fn () => Property::query()->firstOrFail());
        $building = $this->service->create($tenant, 'building', ['property_id' => $property->id, 'name' => 'Annex', 'status' => 'active']);
        $floor = $this->service->create($tenant, 'floor', ['building_id' => $building->id, 'name' => '1st', 'level' => 1, 'status' => 'active']);

        $this->service->update($tenant, 'building', $building->id, ['property_id' => $property->id, 'name' => 'Annex B', 'status' => 'active']);
        $this->assertDatabaseHas('buildings', ['id' => $building->id, 'name' => 'Annex B']);

        $this->service->delete($tenant, 'building', $building->id);
        $this->assertDatabaseMissing('buildings', ['id' => $building->id]);
        $this->assertDatabaseMissing('floors', ['id' => $floor->id]); // composite FK cascade
    }

    public function test_structure_rows_are_invisible_across_tenants(): void
    {
        $tenantA = $this->tenantA();
        $propertyA = $this->withinTenant($tenantA, fn () => Property::query()->firstOrFail());
        $building = $this->service->create($tenantA, 'building', ['property_id' => $propertyA->id, 'name' => 'Secret Wing', 'status' => 'active']);

        $tenantB = $this->makeTenant('rival');

        // Tenant B cannot see tenant A's building through the scoped query.
        $this->withinTenant($tenantB, function () use ($building) {
            $this->assertNull(Building::query()->find($building->id));
            $this->assertSame(0, Building::query()->count());
        });

        // Cross-tenant read is only possible through the explicit escape hatch.
        $this->assertNotNull(Building::acrossTenants()->find($building->id));
    }

    public function test_cannot_parent_a_building_on_another_tenants_property(): void
    {
        $tenantA = $this->tenantA();
        $propertyA = $this->withinTenant($tenantA, fn () => Property::query()->firstOrFail());
        $tenantB = $this->makeTenant('rival');

        // Forging tenant A's property id while acting as tenant B is rejected.
        $this->expectException(ModelNotFoundException::class);
        $this->service->create($tenantB, 'building', ['property_id' => $propertyA->id, 'name' => 'Intruder', 'status' => 'active']);
    }

    public function test_console_renders_for_owner_and_store_requires_manage(): void
    {
        $owner = User::where('email', 'owner@addisgrand.test')->firstOrFail();

        $this->actingAs($owner)
            ->get('http://addisgrand.betanor.et/structure')
            ->assertOk()
            ->assertSee('Business structure');

        // Owner (has structure.manage) can add a department.
        $this->actingAs($owner)
            ->post('http://addisgrand.betanor.et/structure/department', ['name' => 'Housekeeping', 'status' => 'active'])
            ->assertRedirect();
        $this->assertDatabaseHas('departments', ['name' => 'Housekeeping', 'tenant_id' => $this->tenantA()->id]);
    }

    public function test_member_without_view_permission_is_forbidden(): void
    {
        $waiter = $this->makeMember($this->tenantA(), 'waiter', 'waiter@addisgrand.test');

        $this->actingAs($waiter)
            ->get('http://addisgrand.betanor.et/structure')
            ->assertForbidden();
    }
}
