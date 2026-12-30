<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Domain\Access\AccessManager;
use App\Domain\Commercial\QuotaService;
use App\Domain\Minibar\Exceptions\MinibarException;
use App\Domain\Minibar\Models\MinibarConsumption;
use App\Domain\Minibar\Models\MinibarItem;
use App\Domain\Minibar\Services\MinibarService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Minibar console (registry module `minibar`). Catalogue + consumption posting.
 * Gated on the `minibar` entitlement; tenant-scoped and audited.
 */
class MinibarController
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly AccessManager $access,
        private readonly QuotaService $quota,
        private readonly MinibarService $service,
    ) {}

    public function index(): View
    {
        $this->gate('minibar.view');

        return view('tenant.minibar', [
            'tenant' => $this->context->tenant(),
            'items' => MinibarItem::query()->orderBy('name')->get(),
            'consumptions' => MinibarConsumption::query()->with('item')->orderByDesc('id')->take(50)->get(),
            'pendingCount' => MinibarConsumption::query()->where('status', 'pending')->count(),
            'categories' => MinibarItem::CATEGORIES,
            'canManage' => $this->access->tenantAllows(Auth::user(), $this->context->tenant(), 'minibar.manage'),
        ]);
    }

    public function storeItem(Request $request): RedirectResponse
    {
        $this->gate('minibar.manage');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'sku' => ['nullable', 'string', 'max:60'],
            'category' => ['required', Rule::in(MinibarItem::CATEGORIES)],
            'price' => ['required', 'numeric', 'min:0', 'max:999999'],
            'par_level' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ]);

        $this->service->createItem([
            'name' => $data['name'],
            'sku' => $data['sku'] ?? null,
            'category' => $data['category'],
            // Major units → integer minor units.
            'price_minor' => (int) round(((float) $data['price']) * 100),
            'par_level' => $data['par_level'] ?? 0,
        ]);

        return back()->with('status', 'Minibar item added.');
    }

    public function postConsumption(Request $request): RedirectResponse
    {
        $this->gate('minibar.manage');

        $data = $request->validate([
            'minibar_item_id' => ['required', 'integer'],
            'location' => ['required', 'string', 'max:160'],
            'quantity' => ['required', 'integer', 'min:1', 'max:999'],
            'charge_to_folio' => ['nullable', 'boolean'],
        ]);

        $item = MinibarItem::query()->find($data['minibar_item_id']);
        abort_if($item === null, 404);

        try {
            $this->service->postConsumption($item, $data['location'], (int) $data['quantity'], [
                'charge_to_folio' => (bool) ($data['charge_to_folio'] ?? true),
            ]);
        } catch (MinibarException $e) {
            return back()->withErrors(['minibar' => $e->getMessage()]);
        }

        return back()->with('status', 'Consumption posted.');
    }

    public function updateConsumption(Request $request, MinibarConsumption $consumption): RedirectResponse
    {
        $this->gate('minibar.manage');

        $data = $request->validate(['action' => ['required', Rule::in(['charge', 'void'])]]);

        try {
            $data['action'] === 'charge'
                ? $this->service->markCharged($consumption)
                : $this->service->void($consumption);
        } catch (MinibarException $e) {
            return back()->withErrors(['minibar' => $e->getMessage()]);
        }

        return back()->with('status', 'Consumption updated.');
    }

    private function gate(string $permission): void
    {
        $tenant = $this->context->tenant();
        abort_if($tenant === null, 404);
        $this->quota->requireFeature($tenant, 'minibar');
        abort_unless($this->access->tenantAllows(Auth::user(), $tenant, $permission), 403);
    }
}
