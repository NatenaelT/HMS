<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Commercial\Models\Plan;
use App\Domain\Commercial\Models\Subscription;
use App\Domain\Pms\Exceptions\RoomUnavailableException;
use App\Domain\Pms\Models\Room;
use App\Domain\Pms\Models\RoomOutOfOrder;
use App\Domain\Pms\Models\RoomType;
use App\Domain\Pms\Services\AvailabilityService;
use App\Domain\Pms\Services\ReservationService;
use App\Domain\Tenancy\Models\Property;
use App\Domain\Tenancy\Models\Tenant;
use Database\Seeders\CommercialCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\ProvisionsTenants;
use Tests\TestCase;

/**
 * AT-03 — booking the last room conflicts; cancel/expiry releases inventory;
 * out-of-order rooms and the stay-overlap rule are respected. True concurrency
 * is enforced by row locks in ReservationService::book (lockForUpdate); this
 * verifies the resulting invariants.
 */
class PmsReservationTest extends TestCase
{
    use ProvisionsTenants, RefreshDatabase;

    private ReservationService $reservations;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CommercialCatalogSeeder::class);
        $this->reservations = app(ReservationService::class);
    }

    /** @return array{0:Tenant,1:RoomType} one room type with a single room */
    private function hotel(string $slug, int $rooms = 1): array
    {
        $tenant = $this->makeTenant($slug);
        $version = Plan::where('key', 'hotel_pro')->first()->versions()->where('version', 1)->first();

        return $this->withinTenant($tenant, function () use ($tenant, $version, $rooms) {
            Subscription::create(['plan_version_id' => $version->id, 'state' => 'active', 'current_period_end' => now()->addMonth()]);
            $property = Property::create(['tenant_id' => $tenant->id, 'name' => 'Hotel', 'status' => 'active']);
            $type = RoomType::create(['tenant_id' => $tenant->id, 'property_id' => $property->id, 'name' => 'Standard', 'base_rate_minor' => 50000]);
            for ($i = 1; $i <= $rooms; $i++) {
                Room::create(['tenant_id' => $tenant->id, 'property_id' => $property->id, 'room_type_id' => $type->id, 'number' => (string) (100 + $i)]);
            }

            return [$tenant, $type];
        });
    }

    public function test_last_room_cannot_be_double_booked(): void
    {
        [$tenant, $type] = $this->hotel('h_a', rooms: 1);

        $this->withinTenant($tenant, function () use ($tenant, $type) {
            $arrival = Carbon::parse('2027-01-10');
            $departure = Carbon::parse('2027-01-12');

            $first = $this->reservations->book($tenant, $type, $arrival, $departure);
            $this->assertSame('confirmed', $first->status);
            $this->assertNotNull($first->room_id);
            $this->assertSame(50000, $first->rate_minor);

            $this->expectException(RoomUnavailableException::class);
            $this->reservations->book($tenant, $type, $arrival->copy(), $departure->copy());
        });
    }

    public function test_cancellation_releases_inventory(): void
    {
        [$tenant, $type] = $this->hotel('h_b', rooms: 1);

        $this->withinTenant($tenant, function () use ($tenant, $type) {
            $arrival = Carbon::parse('2027-02-01');
            $departure = Carbon::parse('2027-02-03');

            $first = $this->reservations->book($tenant, $type, $arrival, $departure);
            $this->reservations->cancel($first, 'guest called');

            // Now the room is free again for the same dates.
            $second = $this->reservations->book($tenant, $type, $arrival->copy(), $departure->copy());
            $this->assertSame('confirmed', $second->status);
        });
    }

    public function test_expired_hold_releases_inventory(): void
    {
        [$tenant, $type] = $this->hotel('h_c', rooms: 1);

        $this->withinTenant($tenant, function () use ($tenant, $type) {
            $arrival = Carbon::parse('2027-03-01');
            $departure = Carbon::parse('2027-03-02');

            $hold = $this->reservations->book($tenant, $type, $arrival, $departure, ['status' => 'hold', 'hold_minutes' => 30]);
            $this->assertSame('hold', $hold->status);

            // Still held: a competing booking fails.
            try {
                $this->reservations->book($tenant, $type, $arrival->copy(), $departure->copy());
                $this->fail('Expected the held room to be unavailable.');
            } catch (RoomUnavailableException) {
                // expected
            }

            // After expiry, the sweeper releases it and the room can be booked.
            $this->travel(31)->minutes();
            $this->assertSame(1, $this->reservations->expireHolds());

            $booked = $this->reservations->book($tenant, $type, $arrival->copy(), $departure->copy());
            $this->assertSame('confirmed', $booked->status);
        });
    }

    public function test_out_of_order_room_cannot_be_booked(): void
    {
        [$tenant, $type] = $this->hotel('h_d', rooms: 1);

        $this->withinTenant($tenant, function () use ($tenant, $type) {
            $room = Room::query()->first();
            RoomOutOfOrder::create([
                'tenant_id' => $tenant->id, 'room_id' => $room->id,
                'start_date' => '2027-04-01', 'end_date' => '2027-04-10', 'reason' => 'Repainting',
            ]);

            $this->expectException(RoomUnavailableException::class);
            $this->reservations->book($tenant, $type, Carbon::parse('2027-04-03'), Carbon::parse('2027-04-05'));
        });
    }

    public function test_non_overlapping_stays_reuse_the_room(): void
    {
        [$tenant, $type] = $this->hotel('h_e', rooms: 1);

        $this->withinTenant($tenant, function () use ($tenant, $type) {
            $a = $this->reservations->book($tenant, $type, Carbon::parse('2027-05-01'), Carbon::parse('2027-05-03'));
            $b = $this->reservations->book($tenant, $type, Carbon::parse('2027-05-03'), Carbon::parse('2027-05-05'));

            $this->assertSame($a->room_id, $b->room_id); // same room, back-to-back
            $this->assertSame(0, app(AvailabilityService::class)->countAvailable($type->id, Carbon::parse('2027-05-02'), Carbon::parse('2027-05-04')));
        });
    }
}
