<?php

declare(strict_types=1);

namespace App\Domain\Crm\Services;

use App\Domain\Crm\Exceptions\CrmException;
use App\Domain\Crm\Models\EventBooking;
use App\Domain\Crm\Models\Venue;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Venue event bookings with conflict detection (CRM-04). A venue cannot hold
 * two overlapping active bookings; the overlap test runs inside a transaction
 * with a row lock on the venue so concurrent attempts serialise. Half-open
 * interval: [start, end), so back-to-back bookings touching at the boundary
 * do not conflict.
 */
class EventService
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    public function book(Venue $venue, Carbon $start, Carbon $end, array $attributes = []): EventBooking
    {
        if ($end->lte($start)) {
            throw new CrmException('Event end must be after its start.');
        }

        return DB::transaction(function () use ($venue, $start, $end, $attributes) {
            // Serialise concurrent bookings for the same venue.
            Venue::query()->lockForUpdate()->findOrFail($venue->id);

            $conflict = EventBooking::query()
                ->where('venue_id', $venue->id)
                ->whereIn('status', EventBooking::ACTIVE_STATES)
                ->where('start_at', '<', $end)
                ->where('end_at', '>', $start)
                ->exists();

            if ($conflict) {
                throw new CrmException('The venue is already booked for an overlapping time.');
            }

            return EventBooking::create(array_merge([
                'tenant_id' => $venue->tenant_id,
                'venue_id' => $venue->id,
                'title' => 'Event',
                'status' => 'confirmed',
            ], $attributes, [
                'start_at' => $start,
                'end_at' => $end,
            ]));
        });
    }
}
