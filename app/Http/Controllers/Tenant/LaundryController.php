<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Domain\Access\AccessManager;
use App\Domain\Commercial\QuotaService;
use App\Domain\Laundry\Exceptions\LaundryException;
use App\Domain\Laundry\Models\LaundryOrder;
use App\Domain\Laundry\Models\LaundryOrderItem;
use App\Domain\Laundry\Services\LaundryService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Laundry & valet console (registry module `laundry`). Gated on the `laundry`
 * entitlement; every query tenant-scoped, every mutation authorised + audited.
 */
class LaundryController
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly AccessManager $access,
        private readonly QuotaService $quota,
        private readonly LaundryService $service,
    ) {}

    public function index(Request $request): View
    {
        $this->gate('laundry.view');

        $status = $request->string('status')->toString();

        return view('tenant.laundry', [
            'tenant' => $this->context->tenant(),
            'orders' => LaundryOrder::query()
                ->with('items')
                ->when($status !== '', fn ($q) => $q->where('status', $status))
                ->orderByDesc('id')
                ->get(),
            'openCount' => LaundryOrder::query()->whereIn('status', LaundryOrder::OPEN_STATES)->count(),
            'types' => LaundryOrder::TYPES,
            'services' => LaundryOrderItem::SERVICES,
            'filterStatus' => $status,
            'canManage' => $this->access->tenantAllows(Auth::user(), $this->context->tenant(), 'laundry.manage'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->gate('laundry.manage');

        // Drop blank item rows from the server-rendered form before validation.
        $rows = collect($request->input('items', []))
            ->filter(fn ($i) => is_array($i) && trim((string) ($i['description'] ?? '')) !== '')
            ->values()
            ->all();
        $request->merge(['items' => $rows]);

        $data = $request->validate([
            'type' => ['required', Rule::in(LaundryOrder::TYPES)],
            'customer_name' => ['nullable', 'string', 'max:160'],
            'location' => ['nullable', 'string', 'max:160'],
            'express' => ['nullable', 'boolean'],
            'charge_to_folio' => ['nullable', 'boolean'],
            'promised_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.description' => ['required', 'string', 'max:160'],
            'items.*.service' => ['required', Rule::in(LaundryOrderItem::SERVICES)],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:999'],
            'items.*.unit_price' => ['nullable', 'numeric', 'min:0', 'max:999999'],
        ]);

        if (! empty($data['promised_at'])) {
            $data['promised_at'] = Carbon::parse($data['promised_at']);
        }

        $items = array_map(fn ($i) => [
            'description' => $i['description'],
            'service' => $i['service'],
            'quantity' => (int) $i['quantity'],
            // Major units → integer minor units (no floats stored).
            'unit_price_minor' => isset($i['unit_price']) && $i['unit_price'] !== null && $i['unit_price'] !== ''
                ? (int) round(((float) $i['unit_price']) * 100)
                : 0,
        ], $data['items']);

        $this->service->createOrder($data, $items);

        return back()->with('status', 'Laundry order logged.');
    }

    public function transition(Request $request, LaundryOrder $order): RedirectResponse
    {
        $this->gate('laundry.manage');

        $data = $request->validate(['status' => ['required', 'string', 'max:20']]);

        try {
            $this->service->transition($order, $data['status']);
        } catch (LaundryException $e) {
            return back()->withErrors(['laundry' => $e->getMessage()]);
        }

        return back()->with('status', "Laundry order {$order->reference} updated.");
    }

    private function gate(string $permission): void
    {
        $tenant = $this->context->tenant();
        abort_if($tenant === null, 404);
        $this->quota->requireFeature($tenant, 'laundry');
        abort_unless($this->access->tenantAllows(Auth::user(), $tenant, $permission), 403);
    }
}
