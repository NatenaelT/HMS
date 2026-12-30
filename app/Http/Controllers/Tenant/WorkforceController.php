<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Domain\Access\AccessManager;
use App\Domain\Commercial\QuotaService;
use App\Domain\Hr\Models\Employee;
use App\Domain\Hr\Models\WorkShift;
use App\Domain\Workforce\Exceptions\WorkforceException;
use App\Domain\Workforce\Models\LeaveRequest;
use App\Domain\Workforce\Services\LeaveService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Workforce management console (registry module `workforce_management`). Gated
 * on the `workforce_management` entitlement; tenant-scoped and audited. Adds
 * leave management on top of the existing HR shift scheduler, plus a read-only
 * published-roster overview.
 */
class WorkforceController
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly AccessManager $access,
        private readonly QuotaService $quota,
        private readonly LeaveService $service,
    ) {}

    public function index(): View
    {
        $this->gate('workforce.view');

        return view('tenant.workforce', [
            'tenant' => $this->context->tenant(),
            'employees' => Employee::query()->where('status', 'active')->orderBy('name')->get(),
            'leave' => LeaveRequest::query()->with('employee')->orderByDesc('id')->take(100)->get(),
            'roster' => WorkShift::query()->with('employee')->whereIn('status', ['scheduled', 'published'])
                ->orderBy('starts_at')->take(50)->get(),
            'types' => LeaveRequest::TYPES,
            'canManage' => $this->access->tenantAllows(Auth::user(), $this->context->tenant(), 'workforce.manage'),
        ]);
    }

    public function requestLeave(Request $request): RedirectResponse
    {
        $this->gate('workforce.manage');

        $data = $request->validate([
            'employee_id' => ['required', 'integer'],
            'type' => ['required', Rule::in(LeaveRequest::TYPES)],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['required', 'date'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $employee = Employee::query()->find($data['employee_id']);
        abort_if($employee === null, 404);

        try {
            $this->service->request($employee, $data);
        } catch (WorkforceException $e) {
            return back()->withErrors(['workforce' => $e->getMessage()]);
        }

        return back()->with('status', 'Leave requested.');
    }

    public function decideLeave(Request $request, LeaveRequest $leaveRequest): RedirectResponse
    {
        $this->gate('workforce.manage');

        $data = $request->validate([
            'decision' => ['required', Rule::in(['approved', 'rejected'])],
        ]);

        try {
            $this->service->decide($leaveRequest, $data['decision'], Auth::user()?->name);
        } catch (WorkforceException $e) {
            return back()->withErrors(['workforce' => $e->getMessage()]);
        }

        return back()->with('status', 'Leave '.$data['decision'].'.');
    }

    private function gate(string $permission): void
    {
        $tenant = $this->context->tenant();
        abort_if($tenant === null, 404);
        $this->quota->requireFeature($tenant, 'workforce_management');
        abort_unless($this->access->tenantAllows(Auth::user(), $tenant, $permission), 403);
    }
}
