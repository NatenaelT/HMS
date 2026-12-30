<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Commercial\Exceptions\FeatureNotEntitledException;
use App\Domain\Commercial\QuotaService;
use App\Domain\Fleet\Exceptions\FleetException;
use App\Domain\Fleet\Models\FleetVehicle;
use App\Domain\Fleet\Models\TransportTrip;
use App\Domain\Fleet\Services\FleetService;
use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ProvisionsTenants;
use Tests\TestCase;

/**
 * Transportation & Fleet module (registry `transportation_fleet`): capacity and
 * availability guards, trip lifecycle, entitlement gate and cross-tenant
 * isolation.
 */
class FleetTest extends TestCase
{
    use ProvisionsTenants, RefreshDatabase;

    private function service(): FleetService
    {
        return app(FleetService::class);
    }

    public function test_trip_respects_capacity_and_vehicle_availability(): void
    {
        $tenant = $this->makeTenant('flt_a');

        $this->withinTenant($tenant, function () {
            $svc = $this->service();
            $van = $svc->addVehicle(['name' => 'Shuttle 1', 'type' => 'van', 'capacity' => 6]);

            $trip = $svc->bookTrip($van, ['guest_name' => 'Group', 'pickup' => 'Airport', 'dropoff' => 'Hotel', 'scheduled_for' => '2027-02-01 09:00', 'passengers' => 6]);
            $this->assertSame('scheduled', $trip->status);

            // Over capacity.
            try {
                $svc->bookTrip($van, ['guest_name' => 'Big group', 'pickup' => 'A', 'dropoff' => 'B', 'scheduled_for' => '2027-02-01 10:00', 'passengers' => 7]);
                $this->fail('Expected over-capacity rejection.');
            } catch (FleetException) {
            }

            // Out-of-service vehicle.
            $svc->setVehicleStatus($van, 'maintenance');
            $this->expectException(FleetException::class);
            $svc->bookTrip($van, ['guest_name' => 'X', 'pickup' => 'A', 'dropoff' => 'B', 'scheduled_for' => '2027-02-01 11:00', 'passengers' => 1]);
        });
    }

    public function test_trip_lifecycle_is_enforced(): void
    {
        $tenant = $this->makeTenant('flt_b');

        $this->withinTenant($tenant, function () {
            $svc = $this->service();
            $car = $svc->addVehicle(['name' => 'Sedan', 'type' => 'sedan', 'capacity' => 3]);
            $trip = $svc->bookTrip($car, ['guest_name' => 'Sol', 'pickup' => 'A', 'dropoff' => 'B', 'scheduled_for' => '2027-02-01 08:00', 'passengers' => 2]);

            $svc->transition($trip, 'dispatched');
            $svc->transition($trip, 'completed');
            $this->assertSame('completed', $trip->fresh()->status);

            $this->expectException(FleetException::class);
            $svc->transition($trip->fresh(), 'dispatched');
        });
    }

    public function test_vehicles_are_invisible_across_tenants(): void
    {
        $tenantA = $this->makeTenant('flt_owner');
        $id = null;
        $this->withinTenant($tenantA, function () use (&$id) {
            $id = $this->service()->addVehicle(['name' => 'Secret bus', 'type' => 'bus', 'capacity' => 40])->id;
        });

        $tenantB = $this->makeTenant('flt_rival');
        $this->withinTenant($tenantB, function () use ($id) {
            $this->assertNull(FleetVehicle::query()->find($id));
            $this->assertSame(0, FleetVehicle::query()->count());
            $this->assertSame(0, TransportTrip::query()->count());
        });

        $this->assertNotNull(FleetVehicle::acrossTenants()->find($id));
    }

    public function test_console_entitlement_gate(): void
    {
        $this->seed(DatabaseSeeder::class);

        $owner = User::where('email', 'owner@addisgrand.test')->firstOrFail();
        $this->actingAs($owner)->get('http://addisgrand.betanor.et/fleet')->assertOk()->assertSee('fleet');

        $tenant = Tenant::where('slug', 'lalibelacafe')->firstOrFail();
        $this->assertFalse(app(QuotaService::class)->isFeatureEnabled($tenant, 'transportation_fleet'));
        $this->expectException(FeatureNotEntitledException::class);
        app(QuotaService::class)->requireFeature($tenant, 'transportation_fleet');
    }
}
