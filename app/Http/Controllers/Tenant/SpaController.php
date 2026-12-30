<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Domain\Access\AccessManager;
use App\Domain\Commercial\QuotaService;
use App\Domain\Spa\Exceptions\SpaException;
use App\Domain\Spa\Models\SpaAppointment;
use App\Domain\Spa\Models\SpaService as SpaTreatment;
use App\Domain\Spa\Services\SpaService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Spa & wellness console (registry module `spa_wellness`). Gated on the
 * `spa_wellness` entitlement; tenant-scoped and audited.
 */
class SpaController
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly AccessManager $access,
        private readonly QuotaService $quota,
        private readonly SpaService $service,
    ) {}

    public function index(): View
    {
        $this->gate('spa.view');

        return view('tenant.spa', [
            'tenant' => $this->context->tenant(),
            'treatments' => SpaTreatment::query()->orderBy('name')->get(),
            'appointments' => SpaAppointment::query()->with('service')->orderByDesc('scheduled_for')->take(100)->get(),
            'canManage' => $this->access->tenantAllows(Auth::user(), $this->context->tenant(), 'spa.manage'),
        ]);
    }

    public function storeTreatment(Request $request): RedirectResponse
    {
        $this->gate('spa.manage');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'duration_minutes' => ['required', 'integer', 'min:5', 'max:600'],
            'price' => ['required', 'numeric', 'min:0', 'max:99999999'],
        ]);

        try {
            $this->service->addTreatment([
                'name' => $data['name'],
                'duration_minutes' => (int) $data['duration_minutes'],
                'price_minor' => (int) round(((float) $data['price']) * 100),
            ]);
        } catch (SpaException $e) {
            return back()->withErrors(['spa' => $e->getMessage()]);
        }

        return back()->with('status', 'Treatment added.');
    }

    public function storeAppointment(Request $request): RedirectResponse
    {
        $this->gate('spa.manage');

        $data = $request->validate([
            'spa_service_id' => ['required', 'integer'],
            'guest_name' => ['required', 'string', 'max:160'],
            'therapist' => ['nullable', 'string', 'max:160'],
            'scheduled_for' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $treatment = SpaTreatment::query()->find($data['spa_service_id']);
        abort_if($treatment === null, 404);

        try {
            $this->service->book($treatment, $data);
        } catch (SpaException $e) {
            return back()->withErrors(['spa' => $e->getMessage()]);
        }

        return back()->with('status', 'Appointment booked.');
    }

    public function transition(Request $request, SpaAppointment $appointment): RedirectResponse
    {
        $this->gate('spa.manage');

        $data = $request->validate([
            'status' => ['required', Rule::in(SpaAppointment::STATUSES)],
        ]);

        try {
            $this->service->transition($appointment, $data['status']);
        } catch (SpaException $e) {
            return back()->withErrors(['spa' => $e->getMessage()]);
        }

        return back()->with('status', 'Appointment updated.');
    }

    private function gate(string $permission): void
    {
        $tenant = $this->context->tenant();
        abort_if($tenant === null, 404);
        $this->quota->requireFeature($tenant, 'spa_wellness');
        abort_unless($this->access->tenantAllows(Auth::user(), $tenant, $permission), 403);
    }
}
