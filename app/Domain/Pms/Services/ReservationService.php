<?php

declare(strict_types=1);

namespace App\Domain\Pms\Services;

use App\Domain\Pms\Exceptions\RoomUnavailableException;
use App\Domain\Pms\Models\Reservation;
use App\Domain\Pms\Models\RoomType;
use App\Domain\Tenancy\Models\Tenant;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Reservations and holds (PMS-03/05). Booking assigns a concrete room inside a
 * locked transaction: concurrent attempts on the last free room serialise on the
 * room row locks, so exactly one wins and the other gets a conflict (AT-03).
 * Cancelled/expired/no-show reservations leave ACTIVE_STATES and release
 * inventory immediately.
 */
class ReservationService
{
    public function __construct(
        private readonly AvailabilityService $availability,
        private readonly RateQuoter $quoter,
        private readonly FolioService $folios,
    ) {}

    /**
     * @param array{status?:string, source?:string, adults?:int, deposit_minor?:int,
     *     guest_id?:int|null, hold_minutes?:int|null, notes?:string|null} $options
     */
    public function book(Tenant $tenant, RoomType $roomType, Carbon $arrival, Carbon $departure, array $options = []): Reservation
    {
        if ($departure->lessThanOrEqualTo($arrival)) {
            throw new RoomUnavailableException('Departure must be after arrival.');
        }

        return DB::transaction(function () use ($tenant, $roomType, $arrival, $departure, $options) {
            // Lock the type's rooms so a concurrent booking of the last room blocks
            // here and then re-evaluates against the committed reservation.
            $free = $this->availability->availableRooms($roomType->id, $arrival, $departure, lock: true);
            $room = $free->first();

            if ($room === null) {
                throw new RoomUnavailableException('No rooms of this type are available for the selected dates.');
            }

            $quote = $this->quoter->quote($tenant, $roomType, $arrival);
            $status = $options['status'] ?? 'confirmed';

            $reservation = Reservation::create([
                'property_id' => $roomType->property_id,
                'room_type_id' => $roomType->id,
                'room_id' => $room->id,
                'guest_id' => $options['guest_id'] ?? null,
                'confirmation_number' => $this->confirmationNumber(),
                'source' => $options['source'] ?? 'direct',
                'status' => $status,
                'arrival_date' => $arrival->toDateString(),
                'departure_date' => $departure->toDateString(),
                'adults' => $options['adults'] ?? $roomType->default_occupancy,
                'rate_minor' => $quote['rate_minor'],
                'tax_rate_bps' => $quote['tax_rate_bps'],
                'rate_plan_label' => $quote['label'],
                'deposit_minor' => $options['deposit_minor'] ?? 0,
                'hold_expires_at' => $status === 'hold' && ! empty($options['hold_minutes'])
                    ? now()->addMinutes((int) $options['hold_minutes'])
                    : null,
                'notes' => $options['notes'] ?? null,
            ]);

            $folio = $this->folios->openFor($reservation);

            if (($options['deposit_minor'] ?? 0) > 0) {
                $this->folios->payment($folio, 'deposit', (int) $options['deposit_minor'], $arrival, "deposit:{$reservation->id}");
            }

            return $reservation;
        });
    }

    public function confirmHold(Reservation $reservation): Reservation
    {
        $reservation->update(['status' => 'confirmed', 'hold_expires_at' => null]);

        return $reservation;
    }

    public function cancel(Reservation $reservation, ?string $reason = null): Reservation
    {
        $reservation->update(['status' => 'cancelled', 'notes' => $reason ?? $reservation->notes]);

        return $reservation;
    }

    public function markNoShow(Reservation $reservation): Reservation
    {
        $reservation->update(['status' => 'no_show']);

        return $reservation;
    }

    /** Release expired holds (scheduler-driven; PMS-05). Returns count released. */
    public function expireHolds(): int
    {
        return Reservation::query()
            ->where('status', 'hold')
            ->whereNotNull('hold_expires_at')
            ->where('hold_expires_at', '<=', now())
            ->update(['status' => 'cancelled']);
    }

    private function confirmationNumber(): string
    {
        return 'BNR-'.now()->format('ymd').'-'.Str::upper(Str::random(5));
    }
}
