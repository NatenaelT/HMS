<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Domain\Access\AccessManager;
use App\Domain\Commercial\QuotaService;
use App\Domain\Hr\Exceptions\HrException;
use App\Domain\Hr\Models\Employee;
use App\Domain\Hr\Models\PayRun;
use App\Domain\Hr\Services\HrService;
use App\Domain\Hr\Services\PayrollService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * HR & payroll console (CRM-05/06). Staff directory, shift scheduling and
 * payroll runs. Gated on the 'hr' entitlement; every query is tenant-scoped.
 */
class HrController
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly AccessManager $access,
        private readonly QuotaService $quota,
        private readonly HrService $hr,
        private readonly PayrollService $payroll,
    ) {}

    public function index(): View
    {
        $this->gate('hr.view');

        return view('tenant.hr', [
            'tenant' => $this->context->tenant(),
            'employees' => Employee::query()->orderBy('name')->get(),
            'payRuns' => PayRun::query()->with('slips')->orderByDesc('period_start')->take(12)->get(),
        ]);
    }

    public function storeEmployee(Request $request): RedirectResponse
    {
        $this->gate('hr.manage');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'email' => ['nullable', 'email', 'max:160'],
            'job_title' => ['nullable', 'string', 'max:120'],
            'employment_type' => ['required', 'in:full_time,part_time,casual'],
            'pay_basis' => ['required', 'in:monthly,hourly'],
            'base_rate_minor' => ['required', 'integer', 'min:0'],
        ]);

        $this->hr->hire($data['name'], [
            'tenant_id' => $this->context->id(),
            'email' => $data['email'] ?? null,
            'job_title' => $data['job_title'] ?? null,
            'employment_type' => $data['employment_type'],
            'pay_basis' => $data['pay_basis'],
            'base_rate_minor' => $data['base_rate_minor'],
            'hired_on' => now()->toDateString(),
        ]);

        return back()->with('status', 'Employee added.');
    }

    public function scheduleShift(Request $request, Employee $employee): RedirectResponse
    {
        $this->gate('hr.manage');
        $data = $request->validate([
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date', 'after:starts_at'],
        ]);

        try {
            $this->hr->scheduleShift($employee, Carbon::parse($data['starts_at']), Carbon::parse($data['ends_at']));
        } catch (HrException $e) {
            return back()->withErrors(['hr' => $e->getMessage()]);
        }

        return back()->with('status', 'Shift scheduled.');
    }

    public function runPayroll(Request $request): RedirectResponse
    {
        $this->gate('hr.payroll.run');
        $data = $request->validate([
            'period_start' => ['required', 'date'],
            'period_end' => ['required', 'date', 'after_or_equal:period_start'],
        ]);

        $start = Carbon::parse($data['period_start']);
        $end = Carbon::parse($data['period_end']);
        $label = $start->format('Y-m');

        $this->payroll->run($label, $start, $end, 'payroll:'.$label.':'.$start->toDateString());

        return back()->with('status', "Payroll run for {$label} completed.");
    }

    private function gate(string $permission): void
    {
        $tenant = $this->context->tenant();
        $this->quota->requireFeature($tenant, 'hr');
        abort_unless($this->access->tenantAllows(Auth::user(), $tenant, $permission), 403);
    }
}
