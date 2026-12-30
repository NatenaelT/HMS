<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Domain\Access\AccessManager;
use App\Domain\Analytics\Services\AnalyticsService;
use App\Domain\Commercial\QuotaService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * BI & analytics console (registry module `bi_analytics`). Gated on the
 * `bi_analytics` entitlement; read-only and tenant-scoped (reads only through
 * tenant-scoped models, so no cross-tenant data is ever surfaced).
 */
class AnalyticsController
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly AccessManager $access,
        private readonly QuotaService $quota,
        private readonly AnalyticsService $service,
    ) {}

    public function index(Request $request): View
    {
        $tenant = $this->context->tenant();
        abort_if($tenant === null, 404);
        $this->quota->requireFeature($tenant, 'bi_analytics');
        abort_unless($this->access->tenantAllows(Auth::user(), $tenant, 'analytics.view'), 403);

        $from = $request->date('from') ?? now()->startOfMonth();
        $to = $request->date('to') ?? now()->endOfMonth();
        if ($to->lessThan($from)) {
            [$from, $to] = [$to, $from];
        }
        $from = Carbon::parse($from);
        $to = Carbon::parse($to);

        return view('tenant.analytics', [
            'tenant' => $tenant,
            'pnl' => $this->service->profitAndLoss($from, $to),
            'revenueByAccount' => $this->service->revenueByAccount($from, $to),
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
        ]);
    }
}
