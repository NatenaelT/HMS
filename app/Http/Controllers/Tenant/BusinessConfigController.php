<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Domain\Access\AccessManager;
use App\Domain\Tenancy\BusinessConfigService;
use App\Domain\Tenancy\Models\Station;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Tenant business-configuration console (brief §18): manage the organisational
 * structure — properties, buildings, floors, outlets, stations and departments.
 * Viewing needs structure.view; any change needs structure.manage. Everything is
 * scoped to the acting tenant resolved from the host, never from the request.
 */
class BusinessConfigController
{
    /** Validation rules per structure entity. */
    private const RULES = [
        'property' => [
            'name' => ['required', 'string', 'max:120'],
            'timezone' => ['nullable', 'string', 'max:64'],
            'status' => ['required', 'in:active,inactive'],
        ],
        'building' => [
            'property_id' => ['required', 'integer'],
            'name' => ['required', 'string', 'max:120'],
            'code' => ['nullable', 'string', 'max:40'],
            'status' => ['required', 'in:active,inactive'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ],
        'floor' => [
            'building_id' => ['required', 'integer'],
            'name' => ['required', 'string', 'max:120'],
            'code' => ['nullable', 'string', 'max:40'],
            'level' => ['nullable', 'integer', 'min:-10', 'max:300'],
            'status' => ['required', 'in:active,inactive'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
        ],
        'outlet' => [
            'property_id' => ['nullable', 'integer'],
            'name' => ['required', 'string', 'max:120'],
            'type' => ['required', 'in:restaurant,bar,cafe,counter'],
            'status' => ['required', 'in:active,inactive'],
        ],
        'station' => [
            'outlet_id' => ['required', 'integer'],
            'name' => ['required', 'string', 'max:120'],
            'type' => ['required', 'string', 'max:40'],
            'status' => ['required', 'in:active,inactive'],
        ],
        'department' => [
            'name' => ['required', 'string', 'max:120'],
            'code' => ['nullable', 'string', 'max:40'],
            'status' => ['required', 'in:active,inactive'],
        ],
    ];

    public function __construct(
        private readonly TenantContext $context,
        private readonly AccessManager $access,
        private readonly BusinessConfigService $service,
    ) {}

    public function index(): View
    {
        $tenant = $this->authorize('structure.view');

        return view('tenant.structure', [
            'tenant' => $tenant,
            'tree' => $this->service->tree($tenant),
            'stationTypes' => Station::TYPES,
        ]);
    }

    public function store(Request $request, string $type): RedirectResponse
    {
        $tenant = $this->authorize('structure.manage');
        $this->guardType($type);

        $data = $request->validate(self::RULES[$type]);
        $this->service->create($tenant, $type, $data);

        return back()->with('status', ucfirst($type).' added.');
    }

    public function update(Request $request, string $type, int $id): RedirectResponse
    {
        $tenant = $this->authorize('structure.manage');
        $this->guardType($type);

        $data = $request->validate(self::RULES[$type]);
        $this->service->update($tenant, $type, $id, $data);

        return back()->with('status', ucfirst($type).' updated.');
    }

    public function destroy(string $type, int $id): RedirectResponse
    {
        $tenant = $this->authorize('structure.manage');
        $this->guardType($type);

        $this->service->delete($tenant, $type, $id);

        return back()->with('status', ucfirst($type).' removed.');
    }

    private function authorize(string $permission)
    {
        $tenant = $this->context->tenant();
        abort_if($tenant === null, 404);
        abort_unless($this->access->tenantAllows(Auth::user(), $tenant, $permission), 403);

        return $tenant;
    }

    private function guardType(string $type): void
    {
        abort_unless(array_key_exists($type, self::RULES), 404);
    }
}
