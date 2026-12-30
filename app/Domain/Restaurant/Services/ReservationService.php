<?php

declare(strict_types=1);

namespace App\Domain\Restaurant\Services;

use App\Domain\Access\Audit;
use App\Domain\Restaurant\Exceptions\ReservationException;
use App\Domain\Restaurant\Models\DiningTable;
use App\Domain\Restaurant\Models\TableReservation;
use Illuminate\Support\Carbon;

/**
 * Table-reservation domain service. Runs inside the active tenant context; every
 * mutation is audited. A table cannot hold two overlapping active bookings.
 */
class ReservationService
{
    /** @param array<string, mixed> $data */
    public function book(DiningTable $table, array $data): TableReservation
    {
        $party = (int) ($data['party_size'] ?? 0);
        if ($party <= 0) {
            throw new ReservationException('Party size must be positive.');
        }
        if ($table->seats > 0 && $party > $table->seats) {
            throw new ReservationException("Party of {$party} exceeds table capacity of {$table->seats}.");
        }

        $start = Carbon::parse($data['reserved_for']);
        $duration = (int) ($data['duration_minutes'] ?? 90);
        if ($duration <= 0) {
            throw new ReservationException('Duration must be positive.');
        }
        $end = $start->copy()->addMinutes($duration);

        if ($this->hasOverlap($table, $start, $end)) {
            throw new ReservationException('That table is already booked for an overlapping time.');
        }

        $reservation = $table->reservations()->create([
            'guest_name' => $data['guest_name'],
            'guest_phone' => $data['guest_phone'] ?? null,
            'party_size' => $party,
            'reserved_for' => $start,
            'duration_minutes' => $duration,
            'notes' => $data['notes'] ?? null,
        ]);

        Audit::record('reservation.booked', $reservation->tenant_id, 'table_reservation', (string) $reservation->id, null, [
            'table' => $table->name, 'reserved_for' => $start->toDateTimeString(),
        ]);

        return $reservation;
    }

    /** Whether the table already has an active booking overlapping [start, end). */
    public function hasOverlap(DiningTable $table, Carbon $start, Carbon $end, ?int $ignoreId = null): bool
    {
        return $table->reservations()
            ->whereIn('status', TableReservation::ACTIVE)
            ->when($ignoreId !== null, fn ($q) => $q->where('id', '!=', $ignoreId))
            // existing.start < new.end AND existing.end > new.start
            ->where('reserved_for', '<', $end->toDateTimeString())
            ->whereRaw('DATE_ADD(reserved_for, INTERVAL duration_minutes MINUTE) > ?', [$start->toDateTimeString()])
            ->exists();
    }

    public function transition(TableReservation $reservation, string $to): TableReservation
    {
        if (! in_array($to, TableReservation::STATUSES, true)) {
            throw new ReservationException('Invalid reservation status.');
        }

        $allowed = match ($reservation->status) {
            'booked' => ['seated', 'cancelled', 'no_show'],
            'seated' => ['completed', 'cancelled'],
            default => [],
        };
        if (! in_array($to, $allowed, true)) {
            throw new ReservationException("Cannot move a {$reservation->status} reservation to {$to}.");
        }

        $reservation->update(['status' => $to]);
        Audit::record('reservation.'.$to, $reservation->tenant_id, 'table_reservation', (string) $reservation->id, null, []);

        return $reservation;
    }
}
