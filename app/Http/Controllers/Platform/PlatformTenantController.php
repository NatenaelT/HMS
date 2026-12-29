<?php

declare(strict_types=1);

namespace App\Http\Controllers\Platform;

use App\Domain\Access\AccessManager;
use App\Domain\Commercial\Models\Subscription;
use App\Domain\Tenancy\Models\Tenant;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Platform (control-plane) tenant directory. Separate boundary from tenant
 * consoles; only platform staff with the permission may view (PLT-04, SRS §3).
 */
class PlatformTenantController
{
    public function __construct(private readonly AccessManager $access) {}

    public function index(): View
    {
        abort_unless($this->access->platformAllows(Auth::user(), 'platform.tenants.view'), 403);

        $tenants = Tenant::query()->orderBy('name')->get();

        $subscriptions = Subscription::acrossTenants()
            ->with('planVersion.plan')
            ->get()
            ->groupBy('tenant_id');

        return view('platform.tenants', [
            'tenants' => $tenants,
            'subscriptions' => $subscriptions,
        ]);
    }
}
