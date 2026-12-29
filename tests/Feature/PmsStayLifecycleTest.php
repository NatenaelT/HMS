<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Commercial\Models\Plan;
use App\Domain\Commercial\Models\Subscription;
use App\Domain\Pms\Exceptions\DirtyRoomException;
use App\Domain\Pms\Exceptions\PmsException;
use App\Domain\Pms\Models\FolioPosting;
use App\Domain\Pms\Models\HousekeepingTask;
use App\Domain\Pms\Models\Room;
use App\Domain\Pms\Models\RoomType;
use App\Domain\Pms\Services\CheckoutService;
use App\Domain\Pms\Services\FolioService;
use App\Domain\Pms\Services\FrontDeskService;
use App\Domain\Pms\Services\NightAuditService;
use App\Domain\Pms\Services\ReservationService;
use App\Domain\Tenancy\Models\Property;
use Database\Seeders\CommercialCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\ProvisionsTenants;
use Tests\TestCase;

/**
 * AT-04 — check in, post room charges + a POS room-charge transfer, run the
 * night audit twice (no duplicate charges), settle, check out and clean. The
 * folio reconciles to the posting ledger throughout.
 */
class PmsStayLifecycleTest extends TestCase
{
    use ProvisionsTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CommercialCatalogSeeder::class);
    }

    public function test_full_stay_check_in_to_check_out_reconciles(): void
    {
        $tenant = $this->makeTenant('grand');
        $version = Plan::where('key', 'hotel_pro')->first()->versions()->where('version', 1)->first();

        $this->withinTenant($tenant, function () use ($tenant, $version) {
            Subscription::create(['plan_version_id' => $version->id, 'state' => 'active', 'current_period_end' => now()->addMonth()]);
            $property = Property::create(['tenant_id' => $tenant->id, 'name' => 'Grand', 'status' => 'active']);
            $type = RoomType::create(['tenant_id' => $tenant->id, 'property_id' => $property->id, 'name' => 'Deluxe', 'base_rate_minor' => 50000]);
            $room = Room::create(['tenant_id' => $tenant->id, 'property_id' => $property->id, 'room_type_id' => $type->id, 'number' => '201']);

            $reservations = app(ReservationService::class);
            $frontDesk = app(FrontDeskService::class);
            $folios = app(FolioService::class);
            $audit = app(NightAuditService::class);
            $checkout = app(CheckoutService::class);

            $bd = Carbon::parse('2027-01-10');                 // business date = arrival
            $audit->currentBusinessDate($property, $bd);

            // 2-night stay (10th, 11th); departs 12th.
            $reservation = $reservations->book($tenant, $type, $bd->copy(), $bd->copy()->addDays(2));
            $this->assertSame(2, $reservation->nights());
            $this->assertSame(50000, $reservation->rate_minor);

            // Check-in to a clean room.
            $frontDesk->checkIn($reservation);
            $reservation->refresh();
            $this->assertSame('checked_in', $reservation->status);
            $this->assertSame('occupied', $room->refresh()->status);

            $folio = $folios->openFor($reservation);

            // POS room-charge transfer posts exactly once, even if replayed (PMS-08).
            $folios->postPosCharge($folio, orderId: 77, amountMinor: 12000, businessDate: $bd, orderNumber: 'O-77');
            $folios->postPosCharge($folio, orderId: 77, amountMinor: 12000, businessDate: $bd, orderNumber: 'O-77');
            $this->assertSame(1, FolioPosting::where('type', 'pos_charge')->count());

            // Night audit for night 1, run TWICE — no duplicate nightly charge.
            $first = $audit->run($property, $bd->copy());
            $this->assertTrue($first['rolled']);
            $this->assertSame(1, $first['run']->charges_posted);

            $second = $audit->run($property, $bd->copy());
            $this->assertFalse($second['rolled']); // already audited

            // Night 2.
            $audit->run($property, $bd->copy()->addDay());

            $folios->recalculate($folio);
            // 2 nights × 500.00 = 1000.00 room + 15% tax 150.00 + POS 120.00 = 1270.00
            $roomCharges = (int) FolioPosting::where('type', 'room_charge')->sum('amount_minor');
            $tax = (int) FolioPosting::where('type', 'tax')->sum('amount_minor');
            $this->assertSame(100000, $roomCharges);
            $this->assertSame(15000, $tax);
            $this->assertSame(127000, $folio->refresh()->balance_minor);

            // Cannot check out with an open balance.
            try {
                $checkout->checkOut($reservation);
                $this->fail('Expected unsettled balance to block check-out.');
            } catch (PmsException) {
                // expected
            }

            // Settle in full, then check out.
            $folios->payment($folio, 'cash', 127000, $bd, 'pay:res:'.$reservation->id);
            $this->assertSame(0, $folio->refresh()->balance_minor);

            $checkout->checkOut($reservation);
            $reservation->refresh();
            $this->assertSame('checked_out', $reservation->status);
            $this->assertSame('closed', $folio->refresh()->status);

            // Room freed + dirtied, cleaning task raised.
            $room->refresh();
            $this->assertSame('vacant', $room->status);
            $this->assertSame('dirty', $room->housekeeping_status);
            $this->assertSame(1, HousekeepingTask::where('room_id', $room->id)->where('status', 'pending')->count());

            // Folio reconciles: balance == sum of all postings.
            $this->assertSame(
                (int) FolioPosting::where('folio_id', $folio->id)->sum('amount_minor'),
                $folio->balance_minor,
            );
        });
    }

    public function test_dirty_room_blocks_check_in_without_override(): void
    {
        $tenant = $this->makeTenant('grand2');
        $version = Plan::where('key', 'hotel_pro')->first()->versions()->where('version', 1)->first();

        $this->withinTenant($tenant, function () use ($tenant, $version) {
            Subscription::create(['plan_version_id' => $version->id, 'state' => 'active', 'current_period_end' => now()->addMonth()]);
            $property = Property::create(['tenant_id' => $tenant->id, 'name' => 'Grand2', 'status' => 'active']);
            $type = RoomType::create(['tenant_id' => $tenant->id, 'property_id' => $property->id, 'name' => 'Std', 'base_rate_minor' => 40000]);
            $room = Room::create(['tenant_id' => $tenant->id, 'property_id' => $property->id, 'room_type_id' => $type->id, 'number' => '301', 'housekeeping_status' => 'dirty']);

            $reservation = app(ReservationService::class)->book($tenant, $type, Carbon::parse('2027-06-01'), Carbon::parse('2027-06-02'));
            $frontDesk = app(FrontDeskService::class);

            try {
                $frontDesk->checkIn($reservation);
                $this->fail('Dirty room should block check-in.');
            } catch (DirtyRoomException) {
                // expected
            }

            // Authorised override succeeds.
            $frontDesk->checkIn($reservation->refresh(), override: true);
            $this->assertSame('checked_in', $reservation->refresh()->status);
            $this->assertSame('occupied', $room->refresh()->status);
        });
    }
}
