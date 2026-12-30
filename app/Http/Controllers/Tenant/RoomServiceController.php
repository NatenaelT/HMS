<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Domain\Access\AccessManager;
use App\Domain\Commercial\QuotaService;
use App\Domain\Restaurant\Models\MenuItem;
use App\Domain\RoomService\Exceptions\RoomServiceException;
use App\Domain\RoomService\Models\RoomServiceOrder;
use App\Domain\RoomService\Services\RoomServiceOrderService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Room-service console (registry module `room_service`). Gated on the
 * `room_service` entitlement; tenant-scoped and audited.
 */
class RoomServiceController
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly AccessManager $access,
        private readonly QuotaService $quota,
        private readonly RoomServiceOrderService $service,
    ) {}

    public function index(): View
    {
        $this->gate('room_service.view');

        return view('tenant.room-service', [
            'tenant' => $this->context->tenant(),
            'orders' => RoomServiceOrder::query()->with('items')->orderByDesc('id')->take(100)->get(),
            'menuItems' => MenuItem::query()->where('is_available', true)->orderBy('name')->get(),
            'canManage' => $this->access->tenantAllows(Auth::user(), $this->context->tenant(), 'room_service.manage'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->gate('room_service.manage');

        $data = $request->validate([
            'room_number' => ['required', 'string', 'max:40'],
            'guest_name' => ['nullable', 'string', 'max:160'],
            'charge_to_folio' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.menu_item_id' => ['nullable', 'integer'],
            'items.*.description' => ['nullable', 'string', 'max:160'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:99'],
            'items.*.unit_price' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
        ]);

        $items = array_map(fn ($i) => [
            'menu_item_id' => $i['menu_item_id'] ?? null,
            'description' => $i['description'] ?? null,
            'quantity' => (int) $i['quantity'],
            'unit_price_minor' => isset($i['unit_price']) && $i['unit_price'] !== null && $i['unit_price'] !== ''
                ? (int) round(((float) $i['unit_price']) * 100)
                : 0,
        ], $data['items']);

        try {
            $this->service->createOrder([
                'room_number' => $data['room_number'],
                'guest_name' => $data['guest_name'] ?? null,
                'charge_to_folio' => (bool) ($data['charge_to_folio'] ?? true),
                'notes' => $data['notes'] ?? null,
            ], $items);
        } catch (RoomServiceException $e) {
            return back()->withErrors(['room_service' => $e->getMessage()]);
        }

        return back()->with('status', 'Order placed.');
    }

    public function transition(Request $request, RoomServiceOrder $order): RedirectResponse
    {
        $this->gate('room_service.manage');

        $data = $request->validate([
            'status' => ['required', Rule::in(['preparing', 'delivered', 'cancelled'])],
        ]);

        try {
            $this->service->transition($order, $data['status']);
        } catch (RoomServiceException $e) {
            return back()->withErrors(['room_service' => $e->getMessage()]);
        }

        return back()->with('status', 'Order updated.');
    }

    private function gate(string $permission): void
    {
        $tenant = $this->context->tenant();
        abort_if($tenant === null, 404);
        $this->quota->requireFeature($tenant, 'room_service');
        abort_unless($this->access->tenantAllows(Auth::user(), $tenant, $permission), 403);
    }
}
