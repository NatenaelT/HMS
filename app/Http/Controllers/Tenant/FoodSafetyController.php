<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Domain\Access\AccessManager;
use App\Domain\Commercial\QuotaService;
use App\Domain\FoodSafety\Models\FoodSafetyCheck;
use App\Domain\FoodSafety\Services\FoodSafetyService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Food safety (HACCP) console (registry module `food_safety`). Gated on the
 * `food_safety` entitlement; tenant-scoped and audited.
 */
class FoodSafetyController
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly AccessManager $access,
        private readonly QuotaService $quota,
        private readonly FoodSafetyService $service,
    ) {}

    public function index(): View
    {
        $this->gate('food_safety.view');

        return view('tenant.food-safety', [
            'tenant' => $this->context->tenant(),
            'checks' => FoodSafetyCheck::query()->orderByDesc('id')->take(100)->get(),
            'failures' => FoodSafetyCheck::query()->where('passed', false)->count(),
            'types' => FoodSafetyCheck::CHECK_TYPES,
            'canManage' => $this->access->tenantAllows(Auth::user(), $this->context->tenant(), 'food_safety.manage'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->gate('food_safety.manage');

        $data = $request->validate([
            'area' => ['required', 'string', 'max:160'],
            'check_type' => ['required', Rule::in(FoodSafetyCheck::CHECK_TYPES)],
            'reading' => ['nullable', 'numeric', 'min:-50', 'max:200'],
            'passed' => ['nullable', 'boolean'],
            'threshold_note' => ['nullable', 'string', 'max:200'],
            'corrective_action' => ['nullable', 'string', 'max:2000'],
            'checked_by' => ['nullable', 'string', 'max:160'],
            'checked_at' => ['nullable', 'date'],
        ]);

        $this->service->logCheck([
            'area' => $data['area'],
            'check_type' => $data['check_type'],
            // Degrees → integer tenths (no floats stored).
            'reading_tenths' => isset($data['reading']) && $data['reading'] !== null && $data['reading'] !== ''
                ? (int) round(((float) $data['reading']) * 10)
                : null,
            'passed' => (bool) ($data['passed'] ?? true),
            'threshold_note' => $data['threshold_note'] ?? null,
            'corrective_action' => $data['corrective_action'] ?? null,
            'checked_by' => $data['checked_by'] ?? null,
            'checked_at' => ! empty($data['checked_at']) ? Carbon::parse($data['checked_at']) : now(),
        ]);

        return back()->with('status', 'Check recorded.');
    }

    private function gate(string $permission): void
    {
        $tenant = $this->context->tenant();
        abort_if($tenant === null, 404);
        $this->quota->requireFeature($tenant, 'food_safety');
        abort_unless($this->access->tenantAllows(Auth::user(), $tenant, $permission), 403);
    }
}
