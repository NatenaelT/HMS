<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Domain\Access\AccessManager;
use App\Domain\Bar\Exceptions\BarException;
use App\Domain\Bar\Models\BarTab;
use App\Domain\Bar\Services\BarService;
use App\Domain\Commercial\QuotaService;
use App\Domain\Restaurant\Models\MenuItem;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Bar-management console (registry module `bar_management`). Gated on the
 * `bar_management` entitlement; tenant-scoped and audited.
 */
class BarController
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly AccessManager $access,
        private readonly QuotaService $quota,
        private readonly BarService $service,
    ) {}

    public function index(): View
    {
        $this->gate('bar.view');

        return view('tenant.bar', [
            'tenant' => $this->context->tenant(),
            'tabs' => BarTab::query()->with('items')->orderByDesc('id')->take(100)->get(),
            'menuItems' => MenuItem::query()->where('is_available', true)->orderBy('name')->get(),
            'canManage' => $this->access->tenantAllows(Auth::user(), $this->context->tenant(), 'bar.manage'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->gate('bar.manage');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $this->service->openTab(['name' => $data['name'], 'notes' => $data['notes'] ?? null]);
        } catch (BarException $e) {
            return back()->withErrors(['bar' => $e->getMessage()]);
        }

        return back()->with('status', 'Tab opened.');
    }

    public function addItem(Request $request, BarTab $tab): RedirectResponse
    {
        $this->gate('bar.manage');

        $data = $request->validate([
            'menu_item_id' => ['nullable', 'integer'],
            'description' => ['nullable', 'string', 'max:160'],
            'quantity' => ['required', 'integer', 'min:1', 'max:99'],
            'unit_price' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
        ]);

        try {
            $this->service->addItem($tab, [
                'menu_item_id' => $data['menu_item_id'] ?? null,
                'description' => $data['description'] ?? null,
                'quantity' => (int) $data['quantity'],
                'unit_price_minor' => isset($data['unit_price']) && $data['unit_price'] !== null && $data['unit_price'] !== ''
                    ? (int) round(((float) $data['unit_price']) * 100)
                    : 0,
            ]);
        } catch (BarException $e) {
            return back()->withErrors(['bar' => $e->getMessage()]);
        }

        return back()->with('status', 'Item added.');
    }

    public function action(Request $request, BarTab $tab): RedirectResponse
    {
        $this->gate('bar.manage');

        $data = $request->validate([
            'action' => ['required', Rule::in(['settle', 'void'])],
        ]);

        try {
            $data['action'] === 'settle' ? $this->service->settle($tab) : $this->service->void($tab);
        } catch (BarException $e) {
            return back()->withErrors(['bar' => $e->getMessage()]);
        }

        return back()->with('status', 'Tab updated.');
    }

    private function gate(string $permission): void
    {
        $tenant = $this->context->tenant();
        abort_if($tenant === null, 404);
        $this->quota->requireFeature($tenant, 'bar_management');
        abort_unless($this->access->tenantAllows(Auth::user(), $tenant, $permission), 403);
    }
}
