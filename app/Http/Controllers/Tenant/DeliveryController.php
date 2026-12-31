<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Domain\Access\AccessManager;
use App\Domain\Commercial\QuotaService;
use App\Domain\Delivery\Exceptions\DeliveryException;
use App\Domain\Delivery\Models\DeliveryOrder;
use App\Domain\Delivery\Models\DeliveryRider;
use App\Domain\Delivery\Models\DeliveryZone;
use App\Domain\Delivery\Services\DeliveryService;
use App\Domain\Restaurant\Models\MenuItem;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Food-delivery console (registry module `food_delivery`). Gated on the
 * `food_delivery` entitlement; tenant-scoped and audited.
 */
class DeliveryController
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly AccessManager $access,
        private readonly QuotaService $quota,
        private readonly DeliveryService $service,
    ) {}

    public function index(): View
    {
        $this->gate('delivery.view');

        return view('tenant.delivery', [
            'tenant' => $this->context->tenant(),
            'orders' => DeliveryOrder::query()->with('items')->orderByDesc('id')->take(100)->get(),
            'menuItems' => MenuItem::query()->where('is_available', true)->orderBy('name')->get(),
            'canManage' => $this->access->tenantAllows(Auth::user(), $this->context->tenant(), 'delivery.manage'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->gate('delivery.manage');

        $data = $request->validate([
            'customer_name' => ['required', 'string', 'max:160'],
            'phone' => ['nullable', 'string', 'max:40'],
            'address' => ['required', 'string', 'max:255'],
            'driver_name' => ['nullable', 'string', 'max:160'],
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
                'customer_name' => $data['customer_name'],
                'phone' => $data['phone'] ?? null,
                'address' => $data['address'],
                'driver_name' => $data['driver_name'] ?? null,
                'notes' => $data['notes'] ?? null,
            ], $items);
        } catch (DeliveryException $e) {
            return back()->withErrors(['delivery' => $e->getMessage()]);
        }

        return back()->with('status', 'Delivery order placed.');
    }

    public function assignDriver(Request $request, DeliveryOrder $order): RedirectResponse
    {
        $this->gate('delivery.manage');

        $data = $request->validate(['driver_name' => ['required', 'string', 'max:160']]);

        try {
            $this->service->assignDriver($order, $data['driver_name']);
        } catch (DeliveryException $e) {
            return back()->withErrors(['delivery' => $e->getMessage()]);
        }

        return back()->with('status', 'Driver assigned.');
    }

    public function storeZone(Request $request): RedirectResponse
    {
        $this->gate('delivery.manage');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'outlet_id' => ['nullable', 'integer'],
            'flat_fee' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'min_order' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'free_threshold' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'eta_minutes' => ['nullable', 'integer', 'min:0', 'max:1440'],
        ]);
        $toMinor = fn ($v) => $v === null || $v === '' ? null : (int) round(((float) $v) * 100);

        try {
            $this->service->defineZone([
                'name' => $data['name'],
                'outlet_id' => $data['outlet_id'] ?? null,
                'flat_fee_minor' => $toMinor($data['flat_fee'] ?? 0) ?? 0,
                'min_order_minor' => $toMinor($data['min_order'] ?? 0) ?? 0,
                'free_threshold_minor' => $toMinor($data['free_threshold'] ?? null),
                'eta_minutes' => $data['eta_minutes'] ?? null,
            ]);
        } catch (DeliveryException $e) {
            return back()->withErrors(['delivery' => $e->getMessage()]);
        }

        return back()->with('status', 'Delivery zone saved.');
    }

    public function storeRider(Request $request): RedirectResponse
    {
        $this->gate('delivery.manage');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'phone' => ['nullable', 'string', 'max:40'],
            'vehicle_type' => ['nullable', 'string', 'max:60'],
            'vehicle_reg' => ['nullable', 'string', 'max:60'],
        ]);

        try {
            $this->service->registerRider($this->context->tenant(), $data);
        } catch (\RuntimeException $e) {
            return back()->withErrors(['delivery' => $e->getMessage()]);
        }

        return back()->with('status', 'Rider registered.');
    }

    public function applyZone(Request $request, DeliveryOrder $order): RedirectResponse
    {
        $this->gate('delivery.manage');
        $data = $request->validate(['delivery_zone_id' => ['required', 'integer']]);
        $zone = DeliveryZone::findOrFail($data['delivery_zone_id']);

        try {
            $this->service->applyZone($order, $zone);
        } catch (DeliveryException $e) {
            return back()->withErrors(['delivery' => $e->getMessage()]);
        }

        return back()->with('status', 'Zone applied; delivery fee recalculated.');
    }

    public function assignRider(Request $request, DeliveryOrder $order): RedirectResponse
    {
        $this->gate('delivery.manage');
        $data = $request->validate(['delivery_rider_id' => ['required', 'integer']]);
        $rider = DeliveryRider::findOrFail($data['delivery_rider_id']);

        try {
            $this->service->assignRider($order, $rider);
        } catch (DeliveryException $e) {
            return back()->withErrors(['delivery' => $e->getMessage()]);
        }

        return back()->with('status', 'Rider assigned.');
    }

    public function recordProof(Request $request, DeliveryOrder $order): RedirectResponse
    {
        $this->gate('delivery.manage');
        $data = $request->validate([
            'proof_method' => ['required', Rule::in(DeliveryOrder::PROOF_METHODS)],
            'proof_reference' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $this->service->recordProofOfDelivery($order, $data['proof_method'], $data['proof_reference'] ?? null);
        } catch (DeliveryException $e) {
            return back()->withErrors(['delivery' => $e->getMessage()]);
        }

        return back()->with('status', 'Proof of delivery recorded.');
    }

    public function recordCod(Request $request, DeliveryOrder $order): RedirectResponse
    {
        $this->gate('delivery.manage');
        $data = $request->validate(['collected' => ['required', 'numeric', 'min:0', 'max:99999999']]);

        try {
            $this->service->recordCod($order, (int) round(((float) $data['collected']) * 100));
        } catch (DeliveryException $e) {
            return back()->withErrors(['delivery' => $e->getMessage()]);
        }

        return back()->with('status', 'Cash on delivery reconciled.');
    }

    public function transition(Request $request, DeliveryOrder $order): RedirectResponse
    {
        $this->gate('delivery.manage');

        $data = $request->validate([
            'status' => ['required', Rule::in(['preparing', 'out_for_delivery', 'delivered', 'cancelled'])],
        ]);

        try {
            $this->service->transition($order, $data['status']);
        } catch (DeliveryException $e) {
            return back()->withErrors(['delivery' => $e->getMessage()]);
        }

        return back()->with('status', 'Order updated.');
    }

    private function gate(string $permission): void
    {
        $tenant = $this->context->tenant();
        abort_if($tenant === null, 404);
        $this->quota->requireFeature($tenant, 'food_delivery');
        abort_unless($this->access->tenantAllows(Auth::user(), $tenant, $permission), 403);
    }
}
