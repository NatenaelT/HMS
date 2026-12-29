<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Domain\Access\AccessManager;
use App\Domain\Commercial\QuotaService;
use App\Domain\Deposits\Models\Deposit;
use App\Domain\Deposits\Services\DepositService;
use App\Domain\Pms\Exceptions\PmsException;
use App\Domain\Pms\Models\Guest;
use App\Domain\Pms\Models\Reservation;
use App\Domain\Pms\Models\RoomType;
use App\Domain\Pms\Services\AvailabilityService;
use App\Domain\Pms\Services\CheckoutService;
use App\Domain\Pms\Services\FolioService;
use App\Domain\Pms\Services\FrontDeskService;
use App\Domain\Pms\Services\NightAuditService;
use App\Domain\Pms\Services\ReservationService;
use App\Domain\Tenancy\Models\Property;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Hotel front desk (PMS-02/03/06/08/09/10). Feature-gated on the 'pms'
 * entitlement and permission-checked per action; tenant comes from the host.
 */
class FrontDeskController
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly AccessManager $access,
        private readonly QuotaService $quota,
        private readonly AvailabilityService $availability,
        private readonly ReservationService $reservations,
        private readonly FrontDeskService $frontDesk,
        private readonly FolioService $folios,
        private readonly CheckoutService $checkout,
        private readonly NightAuditService $audit,
        private readonly DepositService $deposits,
    ) {}

    public function index(Request $request): View
    {
        $this->gate('pms.reservations.view');
        $tenant = $this->context->tenant();

        $property = Property::query()->firstOrFail();
        $businessDate = $this->audit->currentBusinessDate($property);

        return view('tenant.frontdesk', [
            'tenant' => $tenant,
            'property' => $property,
            'businessDate' => $businessDate,
            'roomTypes' => RoomType::query()->with('rooms')->get(),
            'arrivals' => Reservation::query()->whereDate('arrival_date', $businessDate)->whereIn('status', ['confirmed', 'hold'])->get(),
            'inHouse' => Reservation::query()->where('status', 'checked_in')->with('room', 'folio')->get(),
            'departures' => Reservation::query()->where('status', 'checked_in')->whereDate('departure_date', $businessDate->copy()->addDay())->get(),
        ]);
    }

    public function book(Request $request): RedirectResponse
    {
        $this->gate('pms.reservations.manage');

        $data = $request->validate([
            'room_type_id' => ['required', 'integer'],
            'arrival_date' => ['required', 'date'],
            'departure_date' => ['required', 'date', 'after:arrival_date'],
            'guest_name' => ['required', 'string', 'max:120'],
            'adults' => ['nullable', 'integer', 'min:1'],
            'deposit_minor' => ['nullable', 'integer', 'min:0'],
        ]);

        $type = RoomType::findOrFail($data['room_type_id']);
        $guest = Guest::create(['name' => $data['guest_name']]);

        return $this->guarded(function () use ($type, $data, $guest) {
            $reservation = $this->reservations->book(
                $this->context->tenant(), $type,
                Carbon::parse($data['arrival_date']), Carbon::parse($data['departure_date']),
                ['guest_id' => $guest->id, 'adults' => $data['adults'] ?? null, 'deposit_minor' => $data['deposit_minor'] ?? 0],
            );

            if (($data['deposit_minor'] ?? 0) > 0) {
                $this->deposits->require(Deposit::HOLDER_RESERVATION, $reservation->id, (int) $data['deposit_minor']);
            }

            return back()->with('status', "Reserved {$reservation->confirmation_number} (room {$reservation->room->number}).");
        });
    }

    public function checkIn(Request $request, Reservation $reservation): RedirectResponse
    {
        $this->gate('pms.frontdesk.operate');
        $override = $request->boolean('override');

        return $this->guarded(function () use ($reservation, $override) {
            $this->frontDesk->checkIn($reservation, $override);

            return back()->with('status', "Checked in {$reservation->confirmation_number}.");
        });
    }

    public function pay(Request $request, Reservation $reservation): RedirectResponse
    {
        $this->gate('pms.folio.manage');
        $data = $request->validate([
            'method' => ['required', 'in:cash,card_ref,mobile,bank'],
            'amount_minor' => ['required', 'integer', 'min:1'],
        ]);

        $folio = $this->folios->openFor($reservation);
        $businessDate = $this->audit->currentBusinessDate(Property::findOrFail($reservation->property_id));
        $this->folios->payment($folio, $data['method'], $data['amount_minor'], $businessDate, 'manual:'.$reservation->id.':'.now()->timestamp);

        return back()->with('status', 'Payment posted to folio.');
    }

    public function checkOut(Request $request, Reservation $reservation): RedirectResponse
    {
        $this->gate('pms.frontdesk.operate');
        $allowTransfer = $request->boolean('allow_transfer');

        return $this->guarded(function () use ($reservation, $allowTransfer) {
            $this->checkout->checkOut($reservation, $allowTransfer);

            return back()->with('status', "Checked out {$reservation->confirmation_number}; room flagged for cleaning.");
        });
    }

    public function nightAudit(Request $request): RedirectResponse
    {
        $this->gate('pms.nightaudit.run');
        $property = Property::findOrFail($request->integer('property_id'));
        $result = $this->audit->run($property);

        $msg = $result['rolled']
            ? "Night audit complete: {$result['run']->charges_posted} room charge(s) posted; business date rolled forward."
            : 'Night audit for this business date was already run; nothing re-posted.';

        return back()->with('status', $msg);
    }

    private function gate(string $permission): void
    {
        $tenant = $this->context->tenant();
        $this->quota->requireFeature($tenant, 'pms');
        abort_unless($this->access->tenantAllows(Auth::user(), $tenant, $permission), 403);
    }

    private function guarded(callable $fn): RedirectResponse
    {
        try {
            return $fn();
        } catch (PmsException $e) {
            return back()->withErrors(['frontdesk' => $e->getMessage()]);
        }
    }
}
