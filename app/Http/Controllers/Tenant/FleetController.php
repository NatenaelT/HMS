<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Domain\Access\AccessManager;
use App\Domain\Commercial\QuotaService;
use App\Domain\Fleet\Exceptions\FleetException;
use App\Domain\Fleet\Models\FleetVehicle;
use App\Domain\Fleet\Models\TransportTrip;
use App\Domain\Fleet\Services\FleetService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Transportation & fleet console (registry module `transportation_fleet`).
 * Gated on the `transportation_fleet` entitlement; tenant-scoped and audited.
 */
class FleetController
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly AccessManager $access,
        private readonly QuotaService $quota,
        private readonly FleetService $service,
    ) {}

    public function index(): View
    {
        $this->gate('transport.view');

        return view('tenant.fleet', [
            'tenant' => $this->context->tenant(),
            'vehicles' => FleetVehicle::query()->orderBy('name')->get(),
            'trips' => TransportTrip::query()->with('vehicle')->orderByDesc('scheduled_for')->take(100)->get(),
            'types' => FleetVehicle::TYPES,
            'statuses' => FleetVehicle::STATUSES,
            'canManage' => $this->access->tenantAllows(Auth::user(), $this->context->tenant(), 'transport.manage'),
        ]);
    }

    public function storeVehicle(Request $request): RedirectResponse
    {
        $this->gate('transport.manage');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'plate' => ['nullable', 'string', 'max:40'],
            'type' => ['required', Rule::in(FleetVehicle::TYPES)],
            'capacity' => ['required', 'integer', 'min:1', 'max:200'],
        ]);

        try {
            $this->service->addVehicle($data);
        } catch (FleetException $e) {
            return back()->withErrors(['fleet' => $e->getMessage()]);
        }

        return back()->with('status', 'Vehicle added.');
    }

    public function bookTrip(Request $request): RedirectResponse
    {
        $this->gate('transport.manage');

        $data = $request->validate([
            'fleet_vehicle_id' => ['required', 'integer'],
            'guest_name' => ['required', 'string', 'max:160'],
            'pickup' => ['required', 'string', 'max:200'],
            'dropoff' => ['required', 'string', 'max:200'],
            'scheduled_for' => ['required', 'date'],
            'passengers' => ['required', 'integer', 'min:1', 'max:200'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $vehicle = FleetVehicle::query()->find($data['fleet_vehicle_id']);
        abort_if($vehicle === null, 404);

        try {
            $this->service->bookTrip($vehicle, $data);
        } catch (FleetException $e) {
            return back()->withErrors(['fleet' => $e->getMessage()]);
        }

        return back()->with('status', 'Trip booked.');
    }

    public function transitionTrip(Request $request, TransportTrip $trip): RedirectResponse
    {
        $this->gate('transport.manage');

        $data = $request->validate([
            'status' => ['required', Rule::in(['dispatched', 'completed', 'cancelled'])],
        ]);

        try {
            $this->service->transition($trip, $data['status']);
        } catch (FleetException $e) {
            return back()->withErrors(['fleet' => $e->getMessage()]);
        }

        return back()->with('status', 'Trip updated.');
    }

    public function vehicleStatus(Request $request, FleetVehicle $vehicle): RedirectResponse
    {
        $this->gate('transport.manage');

        $data = $request->validate([
            'status' => ['required', Rule::in(FleetVehicle::STATUSES)],
        ]);

        try {
            $this->service->setVehicleStatus($vehicle, $data['status']);
        } catch (FleetException $e) {
            return back()->withErrors(['fleet' => $e->getMessage()]);
        }

        return back()->with('status', 'Vehicle updated.');
    }

    private function gate(string $permission): void
    {
        $tenant = $this->context->tenant();
        abort_if($tenant === null, 404);
        $this->quota->requireFeature($tenant, 'transportation_fleet');
        abort_unless($this->access->tenantAllows(Auth::user(), $tenant, $permission), 403);
    }
}
