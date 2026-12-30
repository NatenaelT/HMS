<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Domain\Access\AccessManager;
use App\Domain\Commercial\QuotaService;
use App\Domain\Hr\Models\Employee;
use App\Domain\Maintenance\Exceptions\MaintenanceException;
use App\Domain\Maintenance\Models\MaintenanceAsset;
use App\Domain\Maintenance\Models\WorkOrder;
use App\Domain\Maintenance\Services\MaintenanceService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Engineering & Maintenance console (registry module `engineering_maintenance`).
 * Asset register + work-order workflow. Gated on the `maintenance` entitlement;
 * every query is tenant-scoped and every mutation authorised + audited.
 */
class MaintenanceController
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly AccessManager $access,
        private readonly QuotaService $quota,
        private readonly MaintenanceService $service,
    ) {}

    public function index(Request $request): View
    {
        $this->gate('maintenance.view');

        $status = $request->string('status')->toString();

        $orders = WorkOrder::query()
            ->with(['asset', 'assignee'])
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->orderByRaw("FIELD(priority,'urgent','high','medium','low')")
            ->orderByDesc('id')
            ->get();

        return view('tenant.maintenance', [
            'tenant' => $this->context->tenant(),
            'assets' => MaintenanceAsset::query()->orderBy('name')->get(),
            'orders' => $orders,
            'employees' => Employee::query()->where('status', 'active')->orderBy('name')->get(),
            'openCount' => WorkOrder::query()->whereIn('status', WorkOrder::OPEN_STATES)->count(),
            'dueAssets' => MaintenanceAsset::query()
                ->whereNotNull('next_service_on')
                ->whereDate('next_service_on', '<=', now()->toDateString())
                ->count(),
            'filterStatus' => $status,
            'priorities' => WorkOrder::PRIORITIES,
            'categories' => WorkOrder::CATEGORIES,
            'assetStatuses' => MaintenanceAsset::STATUSES,
            'canManage' => $this->access->tenantAllows(Auth::user(), $this->context->tenant(), 'maintenance.manage'),
        ]);
    }

    public function storeAsset(Request $request): RedirectResponse
    {
        $this->gate('maintenance.assets.manage');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'code' => ['nullable', 'string', 'max:60'],
            'category' => ['required', 'string', 'max:40'],
            'location' => ['nullable', 'string', 'max:160'],
            'status' => ['required', Rule::in(MaintenanceAsset::STATUSES)],
            'service_interval_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
            'last_serviced_on' => ['nullable', 'date'],
        ]);

        $this->service->registerAsset($data);

        return back()->with('status', 'Asset registered.');
    }

    public function storeOrder(Request $request): RedirectResponse
    {
        $this->gate('maintenance.manage');

        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:2000'],
            'asset_id' => ['nullable', 'integer'],
            'assigned_to' => ['nullable', 'integer'],
            'category' => ['required', Rule::in(WorkOrder::CATEGORIES)],
            'priority' => ['required', Rule::in(WorkOrder::PRIORITIES)],
            'location' => ['nullable', 'string', 'max:160'],
            'reported_by' => ['nullable', 'string', 'max:160'],
            'due_at' => ['nullable', 'date'],
        ]);

        if (! empty($data['due_at'])) {
            $data['due_at'] = Carbon::parse($data['due_at']);
        }

        $this->service->raiseWorkOrder($data);

        return back()->with('status', 'Work order raised.');
    }

    public function transition(Request $request, WorkOrder $order): RedirectResponse
    {
        $this->gate('maintenance.manage');

        $data = $request->validate([
            'status' => ['required', 'string', 'max:20'],
            'resolution' => ['nullable', 'string', 'max:2000'],
            'cost' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
        ]);

        $meta = [];
        if (isset($data['resolution'])) {
            $meta['resolution'] = $data['resolution'];
        }
        if (isset($data['cost']) && $data['cost'] !== null && $data['cost'] !== '') {
            // Major units → integer minor units (no floats stored).
            $meta['cost_minor'] = (int) round(((float) $data['cost']) * 100);
        }

        try {
            $this->service->transition($order, $data['status'], $meta);
        } catch (MaintenanceException $e) {
            return back()->withErrors(['maintenance' => $e->getMessage()]);
        }

        return back()->with('status', "Work order {$order->reference} updated.");
    }

    public function assign(Request $request, WorkOrder $order): RedirectResponse
    {
        $this->gate('maintenance.manage');

        $data = $request->validate([
            'employee_id' => ['required', 'integer'],
        ]);

        $employee = Employee::query()->find($data['employee_id']);
        abort_if($employee === null, 404);

        try {
            $this->service->assign($order, $employee);
        } catch (MaintenanceException $e) {
            return back()->withErrors(['maintenance' => $e->getMessage()]);
        }

        return back()->with('status', "Work order {$order->reference} assigned.");
    }

    public function runPreventive(): RedirectResponse
    {
        $this->gate('maintenance.manage');

        $created = $this->service->generateDuePreventiveOrders();

        return back()->with('status', $created === 0
            ? 'No assets were due for preventive service.'
            : "{$created} preventive work order(s) generated.");
    }

    private function gate(string $permission): void
    {
        $tenant = $this->context->tenant();
        abort_if($tenant === null, 404);
        $this->quota->requireFeature($tenant, 'maintenance');
        abort_unless($this->access->tenantAllows(Auth::user(), $tenant, $permission), 403);
    }
}
