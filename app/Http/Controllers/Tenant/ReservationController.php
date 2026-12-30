<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Domain\Access\AccessManager;
use App\Domain\Commercial\QuotaService;
use App\Domain\Restaurant\Exceptions\ReservationException;
use App\Domain\Restaurant\Models\DiningTable;
use App\Domain\Restaurant\Models\TableReservation;
use App\Domain\Restaurant\Services\ReservationService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Table-reservation console (registry module `table_reservation`). Gated on the
 * `table_reservation` entitlement; tenant-scoped and audited.
 */
class ReservationController
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly AccessManager $access,
        private readonly QuotaService $quota,
        private readonly ReservationService $service,
    ) {}

    public function index(): View
    {
        $this->gate('reservations.view');

        return view('tenant.reservations', [
            'tenant' => $this->context->tenant(),
            'tables' => DiningTable::query()->orderBy('name')->get(),
            'reservations' => TableReservation::query()->with('table')
                ->orderByDesc('reserved_for')->take(100)->get(),
            'canManage' => $this->access->tenantAllows(Auth::user(), $this->context->tenant(), 'reservations.manage'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->gate('reservations.manage');

        $data = $request->validate([
            'dining_table_id' => ['required', 'integer'],
            'guest_name' => ['required', 'string', 'max:160'],
            'guest_phone' => ['nullable', 'string', 'max:40'],
            'party_size' => ['required', 'integer', 'min:1', 'max:100'],
            'reserved_for' => ['required', 'date'],
            'duration_minutes' => ['required', 'integer', 'min:15', 'max:600'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $table = DiningTable::query()->find($data['dining_table_id']);
        abort_if($table === null, 404);

        try {
            $this->service->book($table, $data);
        } catch (ReservationException $e) {
            return back()->withErrors(['reservation' => $e->getMessage()]);
        }

        return back()->with('status', 'Reservation booked.');
    }

    public function transition(Request $request, TableReservation $reservation): RedirectResponse
    {
        $this->gate('reservations.manage');

        $data = $request->validate([
            'status' => ['required', Rule::in(TableReservation::STATUSES)],
        ]);

        try {
            $this->service->transition($reservation, $data['status']);
        } catch (ReservationException $e) {
            return back()->withErrors(['reservation' => $e->getMessage()]);
        }

        return back()->with('status', 'Reservation updated.');
    }

    private function gate(string $permission): void
    {
        $tenant = $this->context->tenant();
        abort_if($tenant === null, 404);
        $this->quota->requireFeature($tenant, 'table_reservation');
        abort_unless($this->access->tenantAllows(Auth::user(), $tenant, $permission), 403);
    }
}
