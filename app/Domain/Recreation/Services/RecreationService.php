<?php

declare(strict_types=1);

namespace App\Domain\Recreation\Services;

use App\Domain\Access\Audit;
use App\Domain\Recreation\Exceptions\RecreationException;
use App\Domain\Recreation\Models\GymBooking;
use App\Domain\Recreation\Models\GymClass;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Gym & recreation domain service. Runs inside the active tenant context; every
 * mutation is audited. A class cannot be booked beyond its seat capacity.
 */
class RecreationService
{
    /** @param array<string, mixed> $data */
    public function scheduleClass(array $data): GymClass
    {
        $capacity = (int) ($data['capacity'] ?? 0);
        if ($capacity <= 0) {
            throw new RecreationException('Capacity must be positive.');
        }

        $class = GymClass::create([
            'name' => $data['name'],
            'instructor' => $data['instructor'] ?? null,
            'scheduled_for' => Carbon::parse($data['scheduled_for']),
            'duration_minutes' => (int) ($data['duration_minutes'] ?? 60),
            'capacity' => $capacity,
            'active' => (bool) ($data['active'] ?? true),
        ]);

        Audit::record('recreation.class.scheduled', $class->tenant_id, 'gym_class', (string) $class->id, null, [
            'name' => $class->name, 'capacity' => $capacity,
        ]);

        return $class;
    }

    /** Book a member onto a class, rejecting the booking if it is full. */
    public function book(GymClass $class, string $memberName): GymBooking
    {
        if ($memberName === '') {
            throw new RecreationException('Member name is required.');
        }

        return DB::transaction(function () use ($class, $memberName) {
            $locked = GymClass::query()->lockForUpdate()->findOrFail($class->id);
            if ($locked->seatsLeft() <= 0) {
                throw new RecreationException("Class {$locked->name} is full ({$locked->capacity} seats).");
            }

            $booking = $locked->bookings()->create([
                'member_name' => $memberName,
                'status' => 'booked',
            ]);

            Audit::record('recreation.booking.created', $booking->tenant_id, 'gym_booking', (string) $booking->id, null, [
                'class' => $locked->name, 'member' => $memberName,
            ]);

            return $booking;
        });
    }

    public function setBookingStatus(GymBooking $booking, string $status): GymBooking
    {
        if (! in_array($status, GymBooking::STATUSES, true)) {
            throw new RecreationException('Invalid booking status.');
        }
        $booking->update(['status' => $status]);
        Audit::record('recreation.booking.'.$status, $booking->tenant_id, 'gym_booking', (string) $booking->id, null, []);

        return $booking;
    }
}
