<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Domain\Tenancy\TenantDashboardService;
use App\Support\Tenancy\TenantContext;
use Illuminate\View\View;

/**
 * Tenant admin dashboard (brief §17): a live overview for the acting tenant —
 * subscription, capacity, modules, onboarding and recent activity. Shown to any
 * authenticated member (the tenant.member middleware guarantees membership);
 * all figures are tenant-scoped and resilient.
 */
class DashboardController
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly TenantDashboardService $dashboard,
    ) {}

    public function index(): View
    {
        $tenant = $this->context->tenant();
        abort_if($tenant === null, 404);

        return view('tenant.dashboard', [
            'tenant' => $tenant,
            'data' => $this->dashboard->forTenant($tenant),
        ]);
    }
}
