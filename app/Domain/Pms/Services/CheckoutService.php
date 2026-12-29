<?php

declare(strict_types=1);

namespace App\Domain\Pms\Services;

use App\Domain\Pms\Events\ReservationCheckedOut;
use App\Domain\Pms\Exceptions\PmsException;
use App\Domain\Pms\Models\HousekeepingTask;
use App\Domain\Pms\Models\Reservation;
use App\Domain\Pms\Models\Room;
use Illuminate\Support\Facades\DB;

/**
 * Check-out (PMS-09). Settles the folio, closes it immutably, frees and dirties
 * the room and raises a cleaning task. Refuses to close with an outstanding
 * balance unless an authorised transfer to a corporate/AR account is passed.
 */
class CheckoutService
{
    public function __construct(private readonly FolioService $folios) {}

    public function checkOut(Reservation $reservation, bool $allowBalanceTransfer = false): Reservation
    {
        if ($reservation->status !== 'checked_in') {
            throw new PmsException('Only an in-house reservation can be checked out.');
        }

        $folio = $this->folios->openFor($reservation);
        $this->folios->recalculate($folio);

        if ($folio->balance_minor > 0 && ! $allowBalanceTransfer) {
            throw new PmsException("Folio balance of {$folio->balance_minor} must be settled before check-out.");
        }

        return DB::transaction(function () use ($reservation, $folio) {
            $folio->update(['status' => 'closed', 'closed_at' => now()]);

            $reservation->update(['status' => 'checked_out', 'checked_out_at' => now()]);

            if ($reservation->room_id !== null) {
                Room::query()->where('id', $reservation->room_id)
                    ->update(['status' => 'vacant', 'housekeeping_status' => 'dirty']);

                HousekeepingTask::create([
                    'room_id' => $reservation->room_id,
                    'type' => 'cleaning',
                    'status' => 'pending',
                    'reservation_id' => $reservation->id,
                ]);
            }

            $reservation->refresh();

            // Let finance post the folio revenue to the subledger.
            ReservationCheckedOut::dispatch($reservation, $folio->refresh());

            return $reservation;
        });
    }
}
