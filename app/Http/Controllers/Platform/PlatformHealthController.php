<?php

declare(strict_types=1);

namespace App\Http\Controllers\Platform;

use App\Domain\Access\AccessManager;
use App\Domain\Billing\Models\PaymentAttempt;
use App\Domain\Commercial\Models\Subscription;
use App\Domain\Registry\Models\Domain;
use App\Domain\Tenancy\Models\Tenant;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Platform health & metrics overview (PLT, HST-05). A at-a-glance control-plane
 * dashboard: tenants by status, subscription states, custom-domain pipeline and
 * recent billing activity. Counts only — no tenant-private data is exposed.
 */
class PlatformHealthController
{
    public function __construct(private readonly AccessManager $access) {}

    public function index(): View
    {
        abort_unless($this->access->platformAllows(Auth::user(), 'platform.health.view'), 403);

        $tenantsByStatus = Tenant::query()
            ->selectRaw('status, COUNT(*) as c')
            ->groupBy('status')
            ->pluck('c', 'status');

        $subsByState = Subscription::acrossTenants()
            ->get()
            ->groupBy('state')
            ->map->count();

        $domainsByStatus = Domain::query()
            ->where('type', 'tenant')
            ->selectRaw('status, COUNT(*) as c')
            ->groupBy('status')
            ->pluck('c', 'status');

        $recentPayments = PaymentAttempt::acrossTenants()
            ->latest()
            ->limit(8)
            ->get();

        return view('platform.health', [
            'tenantTotal' => Tenant::count(),
            'tenantsByStatus' => $tenantsByStatus,
            'subsByState' => $subsByState,
            'domainsByStatus' => $domainsByStatus,
            'recentPayments' => $recentPayments,
        ]);
    }
}
