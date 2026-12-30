<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Domain\Access\AccessManager;
use App\Domain\Commercial\QuotaService;
use App\Domain\Sustainability\Models\SustainabilityReading;
use App\Domain\Sustainability\Services\SustainabilityService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Sustainability console (registry module `sustainability`). Utility reading log
 * with per-utility totals. Gated on the `sustainability` entitlement.
 */
class SustainabilityController
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly AccessManager $access,
        private readonly QuotaService $quota,
        private readonly SustainabilityService $service,
    ) {}

    public function index(): View
    {
        $this->gate('sustainability.view');

        return view('tenant.sustainability', [
            'tenant' => $this->context->tenant(),
            'readings' => SustainabilityReading::query()->orderByDesc('period_end')->take(100)->get(),
            'totals' => $this->service->totalsByUtility(),
            'utilities' => SustainabilityReading::UTILITIES,
            'units' => SustainabilityReading::UNITS,
            'canManage' => $this->access->tenantAllows(Auth::user(), $this->context->tenant(), 'sustainability.manage'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->gate('sustainability.manage');

        $data = $request->validate([
            'utility' => ['required', Rule::in(SustainabilityReading::UTILITIES)],
            'location' => ['nullable', 'string', 'max:160'],
            'value_units' => ['required', 'integer', 'min:0'],
            'unit' => ['required', Rule::in(SustainabilityReading::UNITS)],
            'period_start' => ['required', 'date'],
            'period_end' => ['required', 'date', 'after_or_equal:period_start'],
            'recorded_by' => ['nullable', 'string', 'max:160'],
        ]);

        $this->service->recordReading($data);

        return back()->with('status', 'Reading recorded.');
    }

    private function gate(string $permission): void
    {
        $tenant = $this->context->tenant();
        abort_if($tenant === null, 404);
        $this->quota->requireFeature($tenant, 'sustainability');
        abort_unless($this->access->tenantAllows(Auth::user(), $tenant, $permission), 403);
    }
}
