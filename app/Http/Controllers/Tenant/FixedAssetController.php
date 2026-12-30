<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Domain\Access\AccessManager;
use App\Domain\Commercial\QuotaService;
use App\Domain\FixedAssets\Exceptions\FixedAssetException;
use App\Domain\FixedAssets\Models\FixedAsset;
use App\Domain\FixedAssets\Services\FixedAssetService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Fixed-asset register console (registry module `fixed_assets`). Gated on the
 * `fixed_assets` entitlement; tenant-scoped and audited.
 */
class FixedAssetController
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly AccessManager $access,
        private readonly QuotaService $quota,
        private readonly FixedAssetService $service,
    ) {}

    public function index(): View
    {
        $this->gate('assets.view');

        return view('tenant.fixed-assets', [
            'tenant' => $this->context->tenant(),
            'assets' => FixedAsset::query()->orderByDesc('id')->get(),
            'totals' => $this->service->registerTotals(),
            'categories' => FixedAsset::CATEGORIES,
            'canManage' => $this->access->tenantAllows(Auth::user(), $this->context->tenant(), 'assets.manage'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->gate('assets.manage');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'category' => ['required', Rule::in(FixedAsset::CATEGORIES)],
            'asset_tag' => ['nullable', 'string', 'max:60'],
            'acquired_on' => ['required', 'date'],
            'cost' => ['required', 'numeric', 'min:0.01', 'max:99999999'],
            'salvage' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'useful_life_months' => ['required', 'integer', 'min:1', 'max:1200'],
        ]);

        try {
            $this->service->register([
                'name' => $data['name'],
                'category' => $data['category'],
                'asset_tag' => $data['asset_tag'] ?? null,
                'acquired_on' => $data['acquired_on'],
                'cost_minor' => (int) round(((float) $data['cost']) * 100),
                'salvage_minor' => isset($data['salvage']) && $data['salvage'] !== null && $data['salvage'] !== ''
                    ? (int) round(((float) $data['salvage']) * 100)
                    : 0,
                'useful_life_months' => (int) $data['useful_life_months'],
            ]);
        } catch (FixedAssetException $e) {
            return back()->withErrors(['asset' => $e->getMessage()]);
        }

        return back()->with('status', 'Asset registered.');
    }

    public function dispose(Request $request, FixedAsset $asset): RedirectResponse
    {
        $this->gate('assets.manage');

        $data = $request->validate([
            'disposed_on' => ['required', 'date'],
            'proceeds' => ['required', 'numeric', 'min:0', 'max:99999999'],
        ]);

        try {
            $this->service->dispose($asset, $data['disposed_on'], (int) round(((float) $data['proceeds']) * 100));
        } catch (FixedAssetException $e) {
            return back()->withErrors(['asset' => $e->getMessage()]);
        }

        return back()->with('status', 'Asset disposed.');
    }

    private function gate(string $permission): void
    {
        $tenant = $this->context->tenant();
        abort_if($tenant === null, 404);
        $this->quota->requireFeature($tenant, 'fixed_assets');
        abort_unless($this->access->tenantAllows(Auth::user(), $tenant, $permission), 403);
    }
}
