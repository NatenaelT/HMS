<?php

declare(strict_types=1);

namespace App\Domain\Pms\Services;

use App\Domain\Pms\Models\Reservation;
use App\Domain\Pms\Models\Room;
use App\Domain\Pms\Models\RoomOutOfOrder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Live availability (PMS-02/03): computed against active reservations AND
 * out-of-order blocks, not merely housekeeping status. Date ranges are
 * half-open [arrival, departure); night count = departure − arrival.
 */
class AvailabilityService
{
    /** @return Collection<int, Room> rooms of the type free for the whole stay */
    public function availableRooms(int $roomTypeId, Carbon $arrival, Carbon $departure, bool $lock = false): Collection
    {
        $rooms = Room::query()->where('room_type_id', $roomTypeId)->orderBy('number');
        if ($lock) {
            $rooms->lockForUpdate();
        }

        return $rooms->get()->reject(
            fn (Room $room) => $this->isReserved($room->id, $arrival, $departure)
                || $this->isBlocked($room->id, $arrival, $departure),
        )->values();
    }

    public function isReserved(int $roomId, Carbon $arrival, Carbon $departure, ?int $ignoreReservationId = null): bool
    {
        return Reservation::query()
            ->where('room_id', $roomId)
            ->whereIn('status', Reservation::ACTIVE_STATES)
            ->when($ignoreReservationId, fn ($q) => $q->where('id', '!=', $ignoreReservationId))
            ->where('arrival_date', '<', $departure)
            ->where('departure_date', '>', $arrival)
            ->exists();
    }

    public function isBlocked(int $roomId, Carbon $arrival, Carbon $departure): bool
    {
        return RoomOutOfOrder::query()
            ->where('room_id', $roomId)
            ->where('start_date', '<', $departure)
            ->where('end_date', '>', $arrival)
            ->exists();
    }

    public function countAvailable(int $roomTypeId, Carbon $arrival, Carbon $departure): int
    {
        return $this->availableRooms($roomTypeId, $arrival, $departure)->count();
    }
}
