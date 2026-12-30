<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Domain\Access\AccessManager;
use App\Domain\Commercial\QuotaService;
use App\Domain\Hr\Models\Employee;
use App\Domain\Security\Exceptions\SecurityException;
use App\Domain\Security\Models\SecurityIncident;
use App\Domain\Security\Services\SecurityService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Security & incident console (registry module `security_incident`). Gated on
 * the `security_incident` entitlement; tenant-scoped and audited.
 */
class SecurityController
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly AccessManager $access,
        private readonly QuotaService $quota,
        private readonly SecurityService $service,
    ) {}

    public function index(Request $request): View
    {
        $this->gate('security.view');

        $status = $request->string('status')->toString();

        return view('tenant.security', [
            'tenant' => $this->context->tenant(),
            'incidents' => SecurityIncident::query()
                ->with('assignee')
                ->when($status !== '', fn ($q) => $q->where('status', $status))
                ->orderByRaw("FIELD(severity,'critical','major','moderate','minor')")
                ->orderByDesc('id')
                ->get(),
            'employees' => Employee::query()->where('status', 'active')->orderBy('name')->get(),
            'openCount' => SecurityIncident::query()->whereIn('status', SecurityIncident::OPEN_STATES)->count(),
            'types' => SecurityIncident::TYPES,
            'severities' => SecurityIncident::SEVERITIES,
            'filterStatus' => $status,
            'canManage' => $this->access->tenantAllows(Auth::user(), $this->context->tenant(), 'security.manage'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->gate('security.manage');

        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:2000'],
            'type' => ['required', Rule::in(SecurityIncident::TYPES)],
            'severity' => ['required', Rule::in(SecurityIncident::SEVERITIES)],
            'location' => ['nullable', 'string', 'max:160'],
            'assigned_to' => ['nullable', 'integer'],
            'reported_by' => ['nullable', 'string', 'max:160'],
            'authorities_notified' => ['nullable', 'boolean'],
            'occurred_at' => ['nullable', 'date'],
        ]);

        if (! empty($data['occurred_at'])) {
            $data['occurred_at'] = Carbon::parse($data['occurred_at']);
        }

        $this->service->logIncident($data);

        return back()->with('status', 'Incident logged.');
    }

    public function assign(Request $request, SecurityIncident $incident): RedirectResponse
    {
        $this->gate('security.manage');

        $data = $request->validate(['employee_id' => ['required', 'integer']]);
        $employee = Employee::query()->find($data['employee_id']);
        abort_if($employee === null, 404);

        try {
            $this->service->assign($incident, $employee);
        } catch (SecurityException $e) {
            return back()->withErrors(['security' => $e->getMessage()]);
        }

        return back()->with('status', "Incident {$incident->reference} assigned.");
    }

    public function transition(Request $request, SecurityIncident $incident): RedirectResponse
    {
        $this->gate('security.manage');

        $data = $request->validate([
            'status' => ['required', 'string', 'max:20'],
            'action_taken' => ['nullable', 'string', 'max:2000'],
        ]);

        $meta = isset($data['action_taken']) ? ['action_taken' => $data['action_taken']] : [];

        try {
            $this->service->transition($incident, $data['status'], $meta);
        } catch (SecurityException $e) {
            return back()->withErrors(['security' => $e->getMessage()]);
        }

        return back()->with('status', "Incident {$incident->reference} updated.");
    }

    private function gate(string $permission): void
    {
        $tenant = $this->context->tenant();
        abort_if($tenant === null, 404);
        $this->quota->requireFeature($tenant, 'security_incident');
        abort_unless($this->access->tenantAllows(Auth::user(), $tenant, $permission), 403);
    }
}
