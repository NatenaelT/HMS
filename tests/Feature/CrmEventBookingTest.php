<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Crm\Exceptions\CrmException;
use App\Domain\Crm\Models\EventBooking;
use App\Domain\Crm\Models\Venue;
use App\Domain\Crm\Services\EventService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\ProvisionsTenants;
use Tests\TestCase;

/**
 * CRM-04 — a venue cannot hold two overlapping active bookings; back-to-back
 * bookings touching at the boundary are allowed (half-open interval).
 */
class CrmEventBookingTest extends TestCase
{
    use ProvisionsTenants, RefreshDatabase;

    public function test_overlapping_booking_is_rejected_but_adjacent_is_allowed(): void
    {
        $tenant = $this->makeTenant('evt_a');

        $this->withinTenant($tenant, function () use ($tenant) {
            $events = app(EventService::class);
            $venue = Venue::create(['tenant_id' => $tenant->id, 'name' => 'Ballroom', 'capacity' => 200]);

            $events->book($venue, Carbon::parse('2027-01-10 18:00'), Carbon::parse('2027-01-10 22:00'), ['title' => 'Wedding']);

            // Overlaps the first booking.
            try {
                $events->book($venue, Carbon::parse('2027-01-10 21:00'), Carbon::parse('2027-01-10 23:00'), ['title' => 'Clash']);
                $this->fail('Overlapping booking should be rejected.');
            } catch (CrmException) {
                $this->assertTrue(true);
            }

            // Starts exactly when the first ends — allowed.
            $adjacent = $events->book($venue, Carbon::parse('2027-01-10 22:00'), Carbon::parse('2027-01-11 00:00'), ['title' => 'After party']);
            $this->assertNotNull($adjacent->id);

            $this->assertSame(2, EventBooking::query()->where('venue_id', $venue->id)->count());
        });
    }

    public function test_cancelled_booking_frees_the_slot(): void
    {
        $tenant = $this->makeTenant('evt_b');

        $this->withinTenant($tenant, function () use ($tenant) {
            $events = app(EventService::class);
            $venue = Venue::create(['tenant_id' => $tenant->id, 'name' => 'Terrace', 'capacity' => 60]);

            $first = $events->book($venue, Carbon::parse('2027-02-01 10:00'), Carbon::parse('2027-02-01 14:00'), ['title' => 'Conf']);
            $first->update(['status' => 'cancelled']);

            // Same window is now free.
            $again = $events->book($venue, Carbon::parse('2027-02-01 10:00'), Carbon::parse('2027-02-01 14:00'), ['title' => 'Replacement']);
            $this->assertNotNull($again->id);
        });
    }
}
