<?php

declare(strict_types=1);

namespace App\Domain\Pms\Events;

use App\Domain\Pms\Models\Folio;
use App\Domain\Pms\Models\Reservation;
use Illuminate\Foundation\Events\Dispatchable;

/** Fired when a reservation is checked out and its folio closed. */
class ReservationCheckedOut
{
    use Dispatchable;

    public function __construct(public readonly Reservation $reservation, public readonly Folio $folio) {}
}
