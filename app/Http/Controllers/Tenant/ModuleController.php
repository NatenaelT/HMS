<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Domain\Access\AccessManager;
use App\Domain\Registry\Models\ErpModule;
use App\Domain\Registry\TenantModuleCenter;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Tenant module control center (brief §21): shows the acting tenant which ERP
 * modules are active, included but not yet live, available as add-ons, locked
 * behind an upgrade, or still on the roadmap. Read-only and tenant-scoped;
 * entitlements come from the active subscription, never from the browser.
 */
class ModuleController
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly AccessManager $access,
        private readonly TenantModuleCenter $center,
    ) {}

    public function index(): View
    {
        $tenant = $this->context->tenant();
        abort_if($tenant === null, 404);
        abort_unless($this->access->tenantAllows(Auth::user(), $tenant, 'modules.view'), 403);

        return view('tenant.modules', [
            'tenant' => $tenant,
            'center' => $this->center->forTenant($tenant),
            'categories' => ErpModule::CATEGORIES,
        ]);
    }
}
