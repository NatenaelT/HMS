<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Domain\Access\AccessManager;
use App\Domain\Commercial\QuotaService;
use App\Domain\Restaurant\Models\DiningArea;
use App\Domain\Restaurant\Models\DiningTable;
use App\Domain\Restaurant\Models\Order;
use App\Domain\Restaurant\Services\TableService;
use App\Domain\Tenancy\Models\Outlet;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use RuntimeException;

/**
 * Restaurant floor-plan & table management (spec §4). Configuration actions are
 * gated on `restaurant.floor.manage`; live service actions (seat / transfer /
 * combine) on `restaurant.tables.operate`. All feature-gated on the `pos`
 * entitlement; tenant comes from the host, never input.
 */
class FloorController
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly AccessManager $access,
        private readonly QuotaService $quota,
        private readonly TableService $tables,
    ) {}

    public function index(): View
    {
        $this->gate('restaurant.floor.manage');

        return view('tenant.floor', [
            'tenant' => $this->context->tenant(),
            'outlets' => Outlet::query()->orderBy('name')->get(),
            'areas' => DiningArea::query()->orderBy('display_order')->orderBy('name')->get(),
            'tables' => DiningTable::query()->with('area')->orderBy('name')->get(),
            'openOrders' => Order::query()->whereNotIn('status', ['closed', 'void'])->get(),
            'statuses' => DiningTable::STATUSES,
            'areaTypes' => DiningArea::TYPES,
        ]);
    }

    public function storeArea(Request $request): RedirectResponse
    {
        $this->gate('restaurant.floor.manage');
        $data = $request->validate([
            'outlet_id' => ['required', 'integer'],
            'name' => ['required', 'string', 'max:120'],
            'type' => ['required', 'in:'.implode(',', DiningArea::TYPES)],
            'display_order' => ['nullable', 'integer', 'min:0'],
        ]);
        Outlet::findOrFail($data['outlet_id']); // tenant-scoped bind
        $this->guard(fn () => $this->tables->defineArea(
            $data['outlet_id'], $data['name'], $data['type'], $data['display_order'] ?? 0,
        ));

        return back()->with('status', 'Dining area created.');
    }

    public function storeTable(Request $request): RedirectResponse
    {
        $this->gate('restaurant.floor.manage');
        $data = $request->validate([
            'outlet_id' => ['required', 'integer'],
            'name' => ['required', 'string', 'max:120'],
            'code' => ['nullable', 'string', 'max:40'],
            'dining_area_id' => ['nullable', 'integer'],
            'seats' => ['nullable', 'integer', 'min:1', 'max:100'],
            'reservable' => ['nullable', 'boolean'],
        ]);
        Outlet::findOrFail($data['outlet_id']);
        if (! empty($data['dining_area_id'])) {
            DiningArea::findOrFail($data['dining_area_id']);
        }
        $this->guard(fn () => $this->tables->createTable($data['outlet_id'], $data['name'], [
            'code' => $data['code'] ?? null,
            'dining_area_id' => $data['dining_area_id'] ?? null,
            'seats' => $data['seats'] ?? 2,
            'reservable' => (bool) ($data['reservable'] ?? true),
        ]));

        return back()->with('status', 'Table created.');
    }

    public function setStatus(Request $request, DiningTable $table): RedirectResponse
    {
        $this->gate('restaurant.tables.operate');
        $data = $request->validate(['status' => ['required', 'in:'.implode(',', DiningTable::STATUSES)]]);
        $this->guard(fn () => $this->tables->setStatus($table, $data['status']));

        return back()->with('status', 'Table status updated.');
    }

    public function assignWaiter(Request $request, DiningTable $table): RedirectResponse
    {
        $this->gate('restaurant.tables.operate');
        $data = $request->validate(['assigned_waiter_id' => ['nullable', 'integer']]);
        $this->guard(fn () => $this->tables->assignWaiter($table, $data['assigned_waiter_id'] ?? null));

        return back()->with('status', 'Waiter assignment updated.');
    }

    public function transfer(Request $request, Order $order): RedirectResponse
    {
        $this->gate('restaurant.tables.operate');
        $data = $request->validate(['to_table_id' => ['required', 'integer']]);
        $to = DiningTable::findOrFail($data['to_table_id']);
        $this->guard(fn () => $this->tables->transferOrder($order, $to));

        return back()->with('status', "Order {$order->number} transferred to {$to->name}.");
    }

    public function combine(Request $request, DiningTable $table): RedirectResponse
    {
        $this->gate('restaurant.tables.operate');
        $data = $request->validate(['into_table_id' => ['required', 'integer']]);
        $into = DiningTable::findOrFail($data['into_table_id']);
        $moved = $this->guard(fn () => $this->tables->combineTables($table, $into));

        return back()->with('status', "Combined onto {$into->name} ({$moved} order(s) moved).");
    }

    public function rotateQr(DiningTable $table): RedirectResponse
    {
        $this->gate('restaurant.floor.manage');
        $this->tables->rotateQr($table);

        return back()->with('status', 'QR token rotated.');
    }

    public function deactivate(DiningTable $table): RedirectResponse
    {
        $this->gate('restaurant.floor.manage');
        $this->guard(fn () => $this->tables->deactivate($table));

        return back()->with('status', 'Table deactivated.');
    }

    public function activate(DiningTable $table): RedirectResponse
    {
        $this->gate('restaurant.floor.manage');
        $this->tables->activate($table);

        return back()->with('status', 'Table activated.');
    }

    private function gate(string $permission): void
    {
        $tenant = $this->context->tenant();
        $this->quota->requireFeature($tenant, 'pos');
        abort_unless($this->access->tenantAllows(Auth::user(), $tenant, $permission), 403);
    }

    private function guard(callable $fn): mixed
    {
        try {
            return $fn();
        } catch (RuntimeException $e) {
            abort(422, $e->getMessage());
        }
    }
}
