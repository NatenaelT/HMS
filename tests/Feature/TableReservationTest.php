<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Commercial\Exceptions\FeatureNotEntitledException;
use App\Domain\Commercial\QuotaService;
use App\Domain\Restaurant\Exceptions\ReservationException;
use App\Domain\Restaurant\Models\DiningTable;
use App\Domain\Restaurant\Models\TableReservation;
use App\Domain\Restaurant\Services\ReservationService;
use App\Domain\Tenancy\Models\Outlet;
use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ProvisionsTenants;
use Tests\TestCase;

/**
 * Table Reservation module (registry `table_reservation`): overlap guard,
 * capacity guard, lifecycle, entitlement gate and cross-tenant isolation.
 */
class TableReservationTest extends TestCase
{
    use ProvisionsTenants, RefreshDatabase;

    private function service(): ReservationService
    {
        return app(ReservationService::class);
    }

    private function table(int $seats = 4): DiningTable
    {
        $outlet = Outlet::create(['name' => 'Main dining', 'type' => 'restaurant', 'status' => 'active']);

        return DiningTable::create(['outlet_id' => $outlet->id, 'name' => 'T1', 'seats' => $seats, 'status' => 'available']);
    }

    public function test_overlapping_booking_on_same_table_is_rejected(): void
    {
        $tenant = $this->makeTenant('res_a');

        $this->withinTenant($tenant, function () {
            $svc = $this->service();
            $table = $this->table(4);

            $svc->book($table, ['guest_name' => 'Abebe', 'party_size' => 2, 'reserved_for' => '2027-02-01 19:00', 'duration_minutes' => 90]);

            // 19:30 overlaps the 19:00–20:30 booking.
            try {
                $svc->book($table, ['guest_name' => 'Kebede', 'party_size' => 2, 'reserved_for' => '2027-02-01 19:30', 'duration_minutes' => 60]);
                $this->fail('Expected rejection of overlapping booking.');
            } catch (ReservationException) {
            }

            // 20:30 is back-to-back (no overlap) and is allowed.
            $later = $svc->book($table, ['guest_name' => 'Sara', 'party_size' => 2, 'reserved_for' => '2027-02-01 20:30', 'duration_minutes' => 60]);
            $this->assertSame('booked', $later->status);
            $this->assertSame(2, TableReservation::query()->count());
        });
    }

    public function test_party_over_capacity_is_rejected(): void
    {
        $tenant = $this->makeTenant('res_b');

        $this->withinTenant($tenant, function () {
            $table = $this->table(2);
            $this->expectException(ReservationException::class);
            $this->service()->book($table, ['guest_name' => 'Group', 'party_size' => 6, 'reserved_for' => '2027-02-01 12:00']);
        });
    }

    public function test_lifecycle_transitions_are_enforced(): void
    {
        $tenant = $this->makeTenant('res_c');

        $this->withinTenant($tenant, function () {
            $svc = $this->service();
            $r = $svc->book($this->table(), ['guest_name' => 'Hanna', 'party_size' => 2, 'reserved_for' => '2027-02-01 18:00']);

            $svc->transition($r, 'seated');
            $this->assertSame('seated', $r->fresh()->status);
            $svc->transition($r, 'completed');
            $this->assertSame('completed', $r->fresh()->status);

            // Cannot re-transition a completed reservation.
            $this->expectException(ReservationException::class);
            $svc->transition($r->fresh(), 'seated');
        });
    }

    public function test_reservations_are_invisible_across_tenants(): void
    {
        $tenantA = $this->makeTenant('res_owner');
        $id = null;
        $this->withinTenant($tenantA, function () use (&$id) {
            $id = $this->service()->book($this->table(), ['guest_name' => 'Secret', 'party_size' => 2, 'reserved_for' => '2027-02-01 18:00'])->id;
        });

        $tenantB = $this->makeTenant('res_rival');
        $this->withinTenant($tenantB, function () use ($id) {
            $this->assertNull(TableReservation::query()->find($id));
            $this->assertSame(0, TableReservation::query()->count());
        });

        $this->assertNotNull(TableReservation::acrossTenants()->find($id));
    }

    public function test_console_entitlement_gate(): void
    {
        $this->seed(DatabaseSeeder::class);

        $owner = User::where('email', 'owner@addisgrand.test')->firstOrFail();
        $this->actingAs($owner)->get('http://addisgrand.betanor.et/reservations')->assertOk()->assertSee('reservation');

        $tenant = Tenant::where('slug', 'lalibelacafe')->firstOrFail();
        $this->assertFalse(app(QuotaService::class)->isFeatureEnabled($tenant, 'table_reservation'));
        $this->expectException(FeatureNotEntitledException::class);
        app(QuotaService::class)->requireFeature($tenant, 'table_reservation');
    }
}
