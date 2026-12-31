<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Domain\Access\AccessManager;
use App\Domain\Commercial\QuotaService;
use App\Domain\Inventory\Services\FoodCostService;
use App\Domain\Restaurant\Models\MenuCategory;
use App\Domain\Restaurant\Models\MenuItem;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Food costing & profitability report (spec §42). Read-only; estimates derived
 * from configured recipe costs. Feature-gated on the recipe-costing entitlement
 * (`inventory`), permission-gated on inventory.view; tenant from host.
 */
class MenuCostController
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly AccessManager $access,
        private readonly QuotaService $quota,
        private readonly FoodCostService $costing,
    ) {}

    public function index(): View
    {
        $tenant = $this->context->tenant();
        $this->quota->requireFeature($tenant, 'inventory');
        abort_unless($this->access->tenantAllows(Auth::user(), $tenant, 'inventory.view'), 403);

        $items = MenuItem::query()->with('category')->orderBy('name')->get();
        $rows = $items->map(fn (MenuItem $i) => $this->costing->costing($i) + [
            'category_name' => $i->category?->name ?? '—',
        ])->all();

        $categories = MenuCategory::query()->orderBy('name')->get()
            ->map(fn (MenuCategory $c) => ['category' => $c] + $this->costing->categoryCosting($c))
            ->filter(fn ($r) => $r['items'] > 0)
            ->values()
            ->all();

        return view('tenant.menu-cost', [
            'tenant' => $tenant,
            'rows' => $rows,
            'categories' => $categories,
        ]);
    }
}
