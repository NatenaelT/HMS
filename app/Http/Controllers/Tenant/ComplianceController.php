<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Domain\Access\AccessManager;
use App\Domain\Commercial\QuotaService;
use App\Domain\Compliance\Exceptions\ComplianceException;
use App\Domain\Compliance\Models\ComplianceAudit;
use App\Domain\Compliance\Services\ComplianceService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Quality & compliance console (registry module `quality_compliance`). Gated on
 * the `quality_compliance` entitlement; tenant-scoped and audited.
 */
class ComplianceController
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly AccessManager $access,
        private readonly QuotaService $quota,
        private readonly ComplianceService $service,
    ) {}

    public function index(): View
    {
        $this->gate('compliance.view');

        return view('tenant.compliance', [
            'tenant' => $this->context->tenant(),
            'audits' => ComplianceAudit::query()->orderByDesc('id')->get(),
            'openCount' => ComplianceAudit::query()->whereIn('status', ComplianceAudit::OPEN_STATES)->count(),
            'types' => ComplianceAudit::TYPES,
            'canManage' => $this->access->tenantAllows(Auth::user(), $this->context->tenant(), 'compliance.manage'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->gate('compliance.manage');

        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'type' => ['required', Rule::in(ComplianceAudit::TYPES)],
            'auditor' => ['nullable', 'string', 'max:160'],
            'scheduled_for' => ['nullable', 'date'],
        ]);

        if (! empty($data['scheduled_for'])) {
            $data['scheduled_for'] = Carbon::parse($data['scheduled_for'])->toDateString();
        }

        $this->service->scheduleAudit($data);

        return back()->with('status', 'Audit scheduled.');
    }

    public function transition(Request $request, ComplianceAudit $audit): RedirectResponse
    {
        $this->gate('compliance.manage');

        $data = $request->validate([
            'status' => ['required', 'string', 'max:20'],
            'score' => ['nullable', 'integer', 'min:0', 'max:100'],
            'findings' => ['nullable', 'string', 'max:2000'],
        ]);

        $meta = [];
        if (array_key_exists('score', $data)) {
            $meta['score'] = $data['score'];
        }
        if (isset($data['findings'])) {
            $meta['findings'] = $data['findings'];
        }

        try {
            $this->service->transition($audit, $data['status'], $meta);
        } catch (ComplianceException $e) {
            return back()->withErrors(['compliance' => $e->getMessage()]);
        }

        return back()->with('status', "Audit {$audit->reference} updated.");
    }

    private function gate(string $permission): void
    {
        $tenant = $this->context->tenant();
        abort_if($tenant === null, 404);
        $this->quota->requireFeature($tenant, 'quality_compliance');
        abort_unless($this->access->tenantAllows(Auth::user(), $tenant, $permission), 403);
    }
}
