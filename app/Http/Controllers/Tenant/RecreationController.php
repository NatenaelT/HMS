<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Domain\Access\AccessManager;
use App\Domain\Commercial\QuotaService;
use App\Domain\Recreation\Exceptions\RecreationException;
use App\Domain\Recreation\Models\GymBooking;
use App\Domain\Recreation\Models\GymClass;
use App\Domain\Recreation\Services\RecreationService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Gym & recreation console (registry module `gym_recreation`). Gated on the
 * `gym_recreation` entitlement; tenant-scoped and audited.
 */
class RecreationController
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly AccessManager $access,
        private readonly QuotaService $quota,
        private readonly RecreationService $service,
    ) {}

    public function index(): View
    {
        $this->gate('recreation.view');

        return view('tenant.recreation', [
            'tenant' => $this->context->tenant(),
            'classes' => GymClass::query()->withCount(['bookings as active_count' => fn ($q) => $q->whereIn('status', ['booked', 'attended'])])
                ->orderByDesc('scheduled_for')->take(100)->get(),
            'canManage' => $this->access->tenantAllows(Auth::user(), $this->context->tenant(), 'recreation.manage'),
        ]);
    }

    public function storeClass(Request $request): RedirectResponse
    {
        $this->gate('recreation.manage');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'instructor' => ['nullable', 'string', 'max:160'],
            'scheduled_for' => ['required', 'date'],
            'duration_minutes' => ['required', 'integer', 'min:10', 'max:600'],
            'capacity' => ['required', 'integer', 'min:1', 'max:1000'],
        ]);

        try {
            $this->service->scheduleClass($data);
        } catch (RecreationException $e) {
            return back()->withErrors(['recreation' => $e->getMessage()]);
        }

        return back()->with('status', 'Class scheduled.');
    }

    public function book(Request $request, GymClass $gymClass): RedirectResponse
    {
        $this->gate('recreation.manage');

        $data = $request->validate([
            'member_name' => ['required', 'string', 'max:160'],
        ]);

        try {
            $this->service->book($gymClass, $data['member_name']);
        } catch (RecreationException $e) {
            return back()->withErrors(['recreation' => $e->getMessage()]);
        }

        return back()->with('status', 'Member booked.');
    }

    public function bookingStatus(Request $request, GymBooking $booking): RedirectResponse
    {
        $this->gate('recreation.manage');

        $data = $request->validate([
            'status' => ['required', Rule::in(GymBooking::STATUSES)],
        ]);

        try {
            $this->service->setBookingStatus($booking, $data['status']);
        } catch (RecreationException $e) {
            return back()->withErrors(['recreation' => $e->getMessage()]);
        }

        return back()->with('status', 'Booking updated.');
    }

    private function gate(string $permission): void
    {
        $tenant = $this->context->tenant();
        abort_if($tenant === null, 404);
        $this->quota->requireFeature($tenant, 'gym_recreation');
        abort_unless($this->access->tenantAllows(Auth::user(), $tenant, $permission), 403);
    }
}
