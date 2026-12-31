<?php

declare(strict_types=1);

namespace App\Http\Controllers\Public;

use App\Domain\Commercial\QuotaService;
use App\Domain\Restaurant\Services\QrOrderService;
use App\Domain\Tenancy\Models\Outlet;
use App\Domain\Web\Services\PublicMenuService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use RuntimeException;

/**
 * Public, unauthenticated QR table ordering (spec §31). Tenant resolved from the
 * host; the table comes from an unguessable QR token (never a browser-supplied
 * id). The server prices every line from the menu, so no price is trusted from
 * the client, and submissions are idempotent.
 */
class QrOrderController
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly QuotaService $quota,
        private readonly PublicMenuService $menus,
        private readonly QrOrderService $qrOrders,
    ) {}

    public function show(string $token): View
    {
        $tenant = $this->requireFeature('pos');
        $table = $this->menus->tableForToken($token);
        abort_if($table === null, 404);

        $outlet = Outlet::query()->findOrFail($table->outlet_id);
        $order = $this->qrOrders->currentOrder($table);

        return view('public.qr-order', [
            'tenant' => $tenant,
            'table' => $table,
            'token' => $token,
            'outlet' => $outlet,
            'menu' => $this->menus->menu($outlet),
            'order' => $order,
        ]);
    }

    public function submit(Request $request, string $token): RedirectResponse
    {
        $tenant = $this->requireFeature('pos');
        $table = $this->menus->tableForToken($token);
        abort_if($table === null, 404);

        $data = $request->validate([
            'items' => ['required', 'array', 'min:1'],
            'items.*.menu_item_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'integer', 'min:0', 'max:50'],
            'items.*.notes' => ['nullable', 'string', 'max:255'],
            'items.*.modifier_ids' => ['nullable', 'array'],
            // Client-supplied idempotency key; defaults to a fresh one.
            'submission_key' => ['nullable', 'string', 'max:64'],
        ]);

        // Only item id / quantity / modifiers / notes are accepted — never a price.
        $cart = array_values(array_filter(array_map(fn ($row) => [
            'menu_item_id' => (int) $row['menu_item_id'],
            'quantity' => (int) $row['quantity'],
            'modifier_ids' => array_map('intval', $row['modifier_ids'] ?? []),
            'notes' => $row['notes'] ?? null,
        ], $data['items']), fn ($row) => $row['quantity'] > 0));

        $key = $data['submission_key'] ?: (string) Str::uuid();

        try {
            $this->qrOrders->submit($tenant, $table, $cart, $key);
        } catch (RuntimeException $e) {
            return back()->withErrors(['order' => $e->getMessage()]);
        }

        return redirect()->route('public.qr.show', $token)
            ->with('status', 'Order sent. A waiter will confirm it shortly.');
    }

    public function requestWaiter(string $token): RedirectResponse
    {
        $this->requireFeature('pos');
        $table = $this->menus->tableForToken($token);
        abort_if($table === null, 404);
        $this->qrOrders->requestWaiter($table);

        return back()->with('status', 'A waiter has been notified.');
    }

    public function requestBill(string $token): RedirectResponse
    {
        $this->requireFeature('pos');
        $table = $this->menus->tableForToken($token);
        abort_if($table === null, 404);
        $this->qrOrders->requestBill($table);

        return back()->with('status', 'Your bill has been requested.');
    }

    private function requireFeature(string $feature)
    {
        $tenant = $this->context->tenant();
        abort_if($tenant === null || ! $this->quota->isFeatureEnabled($tenant, $feature), 404);

        return $tenant;
    }
}
