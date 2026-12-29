<?php

declare(strict_types=1);

namespace App\Http\Controllers\Platform;

use App\Domain\Access\AccessManager;
use App\Domain\Commercial\Models\Plan;
use App\Domain\Commercial\Models\Subscription;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Platform plans & pricing catalogue. Read-only directory of plans, their
 * versions and live subscriber counts (PLT, SRS §6). Version authoring is a
 * later slice; this gives the control plane visibility it did not have.
 */
class PlatformPlanController
{
    public function __construct(private readonly AccessManager $access) {}

    public function index(): View
    {
        abort_unless(
            $this->access->platformAllows(Auth::user(), 'platform.plans.manage')
            || $this->access->platformAllows(Auth::user(), 'platform.tenants.view'),
            403
        );

        $plans = Plan::query()
            ->with(['versions' => fn ($q) => $q->orderByDesc('version')])
            ->orderBy('name')
            ->get();

        $subscriberCounts = Subscription::acrossTenants()
            ->get()
            ->groupBy('plan_version_id')
            ->map->count();

        return view('platform.plans', [
            'plans' => $plans,
            'subscriberCounts' => $subscriberCounts,
            'canManage' => $this->access->platformAllows(Auth::user(), 'platform.plans.manage'),
        ]);
    }
}
