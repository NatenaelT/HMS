<?php

declare(strict_types=1);

namespace App\Domain\Web\Services;

use App\Domain\Pms\Models\Reservation;

/**
 * Guest self-service lookup (WEB-06). A reservation is reachable only with BOTH
 * its confirmation number and its secret public token — never by guessing or
 * changing an id. Returns null when either is wrong, so the caller 404s.
 */
class GuestPortalService
{
    public function find(string $confirmationNumber, string $token): ?Reservation
    {
        if ($token === '') {
            return null;
        }

        $reservation = Reservation::query()
            ->where('confirmation_number', $confirmationNumber)
            ->whereNotNull('public_token')
            ->with('room', 'roomType', 'folio')
            ->first();

        if ($reservation === null || ! hash_equals((string) $reservation->public_token, $token)) {
            return null;
        }

        return $reservation;
    }
}
