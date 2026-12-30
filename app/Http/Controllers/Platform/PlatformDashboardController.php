<?php

declare(strict_types=1);

namespace App\Http\Controllers\Platform;

use App\Domain\Access\AccessManager;
use App\Domain\Platform\DashboardService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Platform control-plane dashboard (brief §6, §34 top-level Dashboard). All
 * figures are computed live from the database; supports subscription-state and
 * activity-window filters plus a tenant drill-down.
 */
class PlatformDashboardController
{
    public function __construct(
        private readonly AccessManager $access,
        private readonly DashboardService $dashboard,
    ) {}

    public function index(Request $request): View
    {
        abort_unless($this->access->platformAllows(Auth::user(), 'platform.health.view'), 403);

        $filters = [
            'state' => $request->string('state')->toString() ?: null,
            'activity_days' => (int) ($request->integer('activity_days') ?: 14),
        ];

        return view('platform.dashboard', [
            'm' => $this->dashboard->metrics($filters),
            'filters' => $filters,
            'allStates' => ['trial', 'active', 'grace', 'restricted', 'suspended', 'canceled', 'expired'],
        ]);
    }
}
