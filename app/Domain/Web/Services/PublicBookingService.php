<?php

declare(strict_types=1);

namespace App\Domain\Web\Services;

use App\Domain\Pms\Models\Guest;
use App\Domain\Pms\Models\Reservation;
use App\Domain\Pms\Models\RoomType;
use App\Domain\Pms\Services\ReservationService;
use App\Domain\Tenancy\Models\Tenant;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Public (channel) booking (WEB-02). Delegates to the SAME ReservationService as
 * the front desk, so public bookings draw on the identical locked inventory and
 * can never overbook. Issues an unguessable public token for self-service.
 */
class PublicBookingService
{
    public function __construct(private readonly ReservationService $reservations) {}

    public function book(Tenant $tenant, RoomType $roomType, Carbon $arrival, Carbon $departure, string $guestName, ?string $email = null): Reservation
    {
        $guest = Guest::create(['name' => $guestName, 'email' => $email]);

        $reservation = $this->reservations->book($tenant, $roomType, $arrival, $departure, [
            'guest_id' => $guest->id,
            'source' => 'channel',
            'status' => 'confirmed',
        ]);

        $reservation->update(['public_token' => Str::random(48)]);

        return $reservation->refresh();
    }
}
