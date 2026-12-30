<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Domain\Access\AccessManager;
use App\Domain\Commercial\QuotaService;
use App\Domain\Concierge\Exceptions\ConciergeException;
use App\Domain\Concierge\Models\ConciergeRequest;
use App\Domain\Concierge\Services\ConciergeService;
use App\Domain\Hr\Models\Employee;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Concierge & guest-request console (registry module `concierge`). Gated on the
 * `concierge` entitlement; tenant-scoped and audited.
 */
class ConciergeController
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly AccessManager $access,
        private readonly QuotaService $quota,
        private readonly ConciergeService $service,
    ) {}

    public function index(Request $request): View
    {
        $this->gate('concierge.view');

        $status = $request->string('status')->toString();

        return view('tenant.concierge', [
            'tenant' => $this->context->tenant(),
            'requests' => ConciergeRequest::query()
                ->with('assignee')
                ->when($status !== '', fn ($q) => $q->where('status', $status))
                ->orderByRaw("FIELD(priority,'urgent','high','normal','low')")
                ->orderByDesc('id')
                ->get(),
            'employees' => Employee::query()->where('status', 'active')->orderBy('name')->get(),
            'openCount' => ConciergeRequest::query()->whereIn('status', ConciergeRequest::OPEN_STATES)->count(),
            'categories' => ConciergeRequest::CATEGORIES,
            'priorities' => ConciergeRequest::PRIORITIES,
            'filterStatus' => $status,
            'canManage' => $this->access->tenantAllows(Auth::user(), $this->context->tenant(), 'concierge.manage'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->gate('concierge.manage');

        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'details' => ['nullable', 'string', 'max:2000'],
            'category' => ['required', Rule::in(ConciergeRequest::CATEGORIES)],
            'priority' => ['required', Rule::in(ConciergeRequest::PRIORITIES)],
            'guest_name' => ['nullable', 'string', 'max:160'],
            'location' => ['nullable', 'string', 'max:160'],
            'assigned_to' => ['nullable', 'integer'],
            'logged_by' => ['nullable', 'string', 'max:160'],
            'due_at' => ['nullable', 'date'],
        ]);

        if (! empty($data['due_at'])) {
            $data['due_at'] = Carbon::parse($data['due_at']);
        }

        $this->service->logRequest($data);

        return back()->with('status', 'Request logged.');
    }

    public function assign(Request $request, ConciergeRequest $conciergeRequest): RedirectResponse
    {
        $this->gate('concierge.manage');

        $data = $request->validate(['employee_id' => ['required', 'integer']]);
        $employee = Employee::query()->find($data['employee_id']);
        abort_if($employee === null, 404);

        try {
            $this->service->assign($conciergeRequest, $employee);
        } catch (ConciergeException $e) {
            return back()->withErrors(['concierge' => $e->getMessage()]);
        }

        return back()->with('status', "Request {$conciergeRequest->reference} assigned.");
    }

    public function transition(Request $request, ConciergeRequest $conciergeRequest): RedirectResponse
    {
        $this->gate('concierge.manage');

        $data = $request->validate(['status' => ['required', 'string', 'max:20']]);

        try {
            $this->service->transition($conciergeRequest, $data['status']);
        } catch (ConciergeException $e) {
            return back()->withErrors(['concierge' => $e->getMessage()]);
        }

        return back()->with('status', "Request {$conciergeRequest->reference} updated.");
    }

    private function gate(string $permission): void
    {
        $tenant = $this->context->tenant();
        abort_if($tenant === null, 404);
        $this->quota->requireFeature($tenant, 'concierge');
        abort_unless($this->access->tenantAllows(Auth::user(), $tenant, $permission), 403);
    }
}
