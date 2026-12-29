<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Commercial\Models\Plan;
use App\Domain\Commercial\Models\Subscription;
use App\Domain\Pms\Models\Reservation;
use App\Domain\Pms\Models\Room;
use App\Domain\Pms\Models\RoomType;
use App\Domain\Pms\Services\ReservationService;
use App\Domain\Tenancy\Models\Property;
use App\Domain\Tenancy\Models\Tenant;
use Database\Seeders\CommercialCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\ProvisionsTenants;
use Tests\TestCase;

/**
 * AT-01 / NFR-01 — PMS rooms, reservations and folios are tenant-isolated; a
 * foreign reservation id is invisible to another tenant.
 */
class PmsIsolationTest extends TestCase
{
    use ProvisionsTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CommercialCatalogSeeder::class);
    }

    private function hotelWithReservation(string $slug): Tenant
    {
        $tenant = $this->makeTenant($slug);
        $version = Plan::where('key', 'hotel_pro')->first()->versions()->where('version', 1)->first();

        $this->withinTenant($tenant, function () use ($tenant, $version, $slug) {
            Subscription::create(['plan_version_id' => $version->id, 'state' => 'active', 'current_period_end' => now()->addMonth()]);
            $property = Property::create(['tenant_id' => $tenant->id, 'name' => $slug, 'status' => 'active']);
            $type = RoomType::create(['tenant_id' => $tenant->id, 'property_id' => $property->id, 'name' => 'Std', 'base_rate_minor' => 40000]);
            Room::create(['tenant_id' => $tenant->id, 'property_id' => $property->id, 'room_type_id' => $type->id, 'number' => '100']);
            app(ReservationService::class)->book($tenant, $type, Carbon::parse('2027-07-01'), Carbon::parse('2027-07-03'));
        });

        return $tenant;
    }

    public function test_reservations_and_rooms_are_scoped_to_their_tenant(): void
    {
        $tenantA = $this->hotelWithReservation('hotel_x');
        $tenantB = $this->hotelWithReservation('hotel_y');

        $foreignId = $this->withinTenant($tenantA, fn () => Reservation::query()->firstOrFail()->id);

        $this->withinTenant($tenantB, function () use ($foreignId) {
            $this->assertSame(1, Reservation::query()->count());
            $this->assertSame(1, Room::query()->count());
            $this->assertNull(Reservation::query()->find($foreignId));
        });
    }
}
