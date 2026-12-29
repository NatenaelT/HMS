<?php

declare(strict_types=1);

namespace App\Domain\Pms\Services;

use App\Domain\Pms\Exceptions\DirtyRoomException;
use App\Domain\Pms\Exceptions\PmsException;
use App\Domain\Pms\Models\Reservation;
use App\Domain\Pms\Models\Room;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Front-desk operations (PMS-06/07). Check-in changes room occupancy atomically
 * and refuses a dirty room unless an authorised override is passed. Room moves
 * preserve the folio and re-check availability.
 */
class FrontDeskService
{
    public function __construct(private readonly FolioService $folios, private readonly AvailabilityService $availability) {}

    public function checkIn(Reservation $reservation, bool $override = false): Reservation
    {
        if (! in_array($reservation->status, ['confirmed', 'hold'], true)) {
            throw new PmsException("Reservation {$reservation->confirmation_number} cannot be checked in from status {$reservation->status}.");
        }
        if ($reservation->room_id === null) {
            throw new PmsException('No room is assigned to this reservation.');
        }

        return DB::transaction(function () use ($reservation, $override) {
            $room = Room::query()->lockForUpdate()->findOrFail($reservation->room_id);

            if (! $room->isReadyForArrival() && ! $override) {
                throw new DirtyRoomException("Room {$room->number} is {$room->housekeeping_status}; an authorised override is required.");
            }
            if (! $room->isVacant()) {
                throw new PmsException("Room {$room->number} is already occupied.");
            }

            $room->update(['status' => 'occupied']);
            $reservation->update([
                'status' => 'checked_in',
                'hold_expires_at' => null,
                'checked_in_at' => now(),
            ]);

            $this->folios->openFor($reservation);

            return $reservation->refresh();
        });
    }

    public function moveRoom(Reservation $reservation, Room $target): Reservation
    {
        if ($reservation->status !== 'checked_in') {
            throw new PmsException('Only an in-house reservation can be moved.');
        }
        if ($this->availability->isReserved($target->id, $reservation->arrival_date, $reservation->departure_date, $reservation->id)
            || ! $target->isVacant()) {
            throw new PmsException("Room {$target->number} is not available for the move.");
        }

        return DB::transaction(function () use ($reservation, $target) {
            Room::query()->where('id', $reservation->room_id)->update(['status' => 'vacant', 'housekeeping_status' => 'dirty']);
            $target->update(['status' => 'occupied']);
            $reservation->update(['room_id' => $target->id]);

            return $reservation->refresh();
        });
    }

    public function extendStay(Reservation $reservation, Carbon $newDeparture): Reservation
    {
        if ($newDeparture->lessThanOrEqualTo($reservation->departure_date)) {
            throw new PmsException('New departure must be later than the current one.');
        }
        if ($this->availability->isReserved($reservation->room_id, $reservation->departure_date, $newDeparture, $reservation->id)) {
            throw new PmsException('The room is not available for the extended nights.');
        }

        $reservation->update(['departure_date' => $newDeparture->toDateString()]);

        return $reservation->refresh();
    }
}
