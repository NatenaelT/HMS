<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public;

use App\Domain\Commercial\QuotaService;
use App\Domain\Messaging\Services\NotificationService;
use App\Domain\Pms\Exceptions\RoomUnavailableException;
use App\Domain\Pms\Models\RoomType;
use App\Domain\Web\Services\CmsService;
use App\Domain\Web\Services\GuestPortalService;
use App\Domain\Web\Services\PublicBookingService;
use App\Domain\Web\Services\PublicMenuService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * Public, unauthenticated guest portal (WEB-01/02/03/06). The tenant is resolved
 * from the host by ResolveTenant; there is no login. Booking draws on the same
 * inventory as the front desk (no overbooking); guest access requires the
 * reservation's secret token; the menu requires a valid QR token.
 */
class PublicPortalController
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly QuotaService $quota,
        private readonly PublicBookingService $booking,
        private readonly GuestPortalService $portal,
        private readonly PublicMenuService $menus,
        private readonly NotificationService $notifications,
        private readonly CmsService $cms,
    ) {}

    public function property(): View
    {
        $tenant = $this->requireFeature('pms');

        $locale = app()->getLocale();

        return view('public.property', [
            'tenant' => $tenant,
            'roomTypes' => RoomType::query()->where('is_active', true)->with('rooms')->get(),
            'hero' => $this->cms->resolvePublished($tenant, 'home', $locale),
            'about' => $this->cms->resolvePublished($tenant, 'about', $locale),
        ]);
    }

    public function book(Request $request): RedirectResponse
    {
        $tenant = $this->requireFeature('pms');

        $data = $request->validate([
            'room_type_id' => ['required', 'integer'],
            'arrival_date' => ['required', 'date', 'after_or_equal:today'],
            'departure_date' => ['required', 'date', 'after:arrival_date'],
            'guest_name' => ['required', 'string', 'max:120'],
            'email' => ['nullable', 'email'],
        ]);

        $type = RoomType::query()->findOrFail($data['room_type_id']);

        try {
            $reservation = $this->booking->book(
                $tenant, $type,
                Carbon::parse($data['arrival_date']), Carbon::parse($data['departure_date']),
                $data['guest_name'], $data['email'] ?? null,
            );
        } catch (RoomUnavailableException $e) {
            return back()->withErrors(['booking' => $e->getMessage()])->withInput();
        }

        // Transactional booking confirmation (service category — always allowed).
        if (! empty($data['email'])) {
            $this->notifications->queueServiceToAddress(
                'email',
                $data['email'],
                "Your booking {$reservation->confirmation_number} is confirmed. "
                    ."Arrival {$reservation->arrival_date}, departure {$reservation->departure_date}.",
                'booking-confirm:'.$reservation->id,
                'Booking confirmed — '.$tenant->name,
            );
        }

        return redirect()->route('public.booking.show', [
            'confirmation' => $reservation->confirmation_number,
            'token' => $reservation->public_token,
        ]);
    }

    public function showBooking(Request $request, string $confirmation): View
    {
        $this->requireFeature('pms');
        $reservation = $this->portal->find($confirmation, (string) $request->query('token', ''));

        abort_if($reservation === null, 404);

        return view('public.booking', ['tenant' => $this->context->tenant(), 'reservation' => $reservation]);
    }

    public function menu(string $token): View
    {
        $this->requireFeature('pos');
        $outlet = $this->menus->outletForToken($token);

        abort_if($outlet === null, 404);

        return view('public.menu', [
            'tenant' => $this->context->tenant(),
            'outlet' => $outlet,
            'menu' => $this->menus->menu($outlet),
        ]);
    }

    private function requireFeature(string $feature)
    {
        $tenant = $this->context->tenant();
        abort_if($tenant === null || ! $this->quota->isFeatureEnabled($tenant, $feature), 404);

        return $tenant;
    }
}
