<?php

declare(strict_types=1);

namespace App\Domain\Tenancy;

use App\Domain\Access\Models\AuditEvent;
use App\Domain\Commercial\QuotaService;
use App\Domain\Registry\TenantModuleCenter;
use App\Domain\Tenancy\Models\Department;
use App\Domain\Tenancy\Models\Membership;
use App\Domain\Tenancy\Models\Outlet;
use App\Domain\Tenancy\Models\Property;
use App\Domain\Tenancy\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Collection;

/**
 * Composes the tenant admin dashboard (brief §17): subscription health, headline
 * counts, capacity usage with upgrade hints, module status, onboarding progress
 * and recent activity. Everything is tenant-scoped and resilient — a failure in
 * one section degrades to empty rather than breaking the page, and no operational
 * figures are shown for modules that are not implemented.
 */
class TenantDashboardService
{
    /** Capacity meters surfaced on the dashboard, with how usage is counted. */
    private const METERS = [
        'properties' => 'Properties',
        'outlets' => 'Outlets',
        'rooms' => 'Rooms',
        'pos_devices' => 'POS devices',
        'active_staff' => 'Active staff',
    ];

    public function __construct(
        private readonly TenantContext $context,
        private readonly QuotaService $quota,
        private readonly TenantModuleCenter $modules,
        private readonly OnboardingService $onboarding,
    ) {}

    public function forTenant(Tenant $tenant): array
    {
        return [
            'subscription' => $this->subscription($tenant),
            'counts' => $this->counts($tenant),
            'capacity' => $this->capacity($tenant),
            'modules' => $this->moduleSummary($tenant),
            'onboarding' => $this->onboardingSummary($tenant),
            'activity' => $this->activity($tenant),
        ];
    }

    private function subscription(Tenant $tenant): array
    {
        try {
            $sub = $this->quota->activeSubscription($tenant);
            if ($sub === null) {
                return ['has' => false, 'plan' => null, 'state' => 'none', 'days_remaining' => null];
            }
            $end = $sub->current_period_end;

            return [
                'has' => true,
                'plan' => $sub->planVersion?->plan?->name,
                'state' => $sub->state,
                'period_end' => $end,
                'days_remaining' => $end ? max(0, (int) now()->diffInDays($end, false)) : null,
            ];
        } catch (\Throwable) {
            return ['has' => false, 'plan' => null, 'state' => 'none', 'days_remaining' => null];
        }
    }

    private function counts(Tenant $tenant): array
    {
        return $this->context->withTenant($tenant, function () use ($tenant) {
            try {
                return [
                    'properties' => Property::query()->count(),
                    'outlets' => Outlet::query()->count(),
                    'departments' => Department::query()->count(),
                    'staff' => Membership::query()->where('tenant_id', $tenant->id)->where('status', 'active')->count(),
                ];
            } catch (\Throwable) {
                return ['properties' => 0, 'outlets' => 0, 'departments' => 0, 'staff' => 0];
            }
        });
    }

    /** @return array<int, array<string,mixed>> only meters the plan constrains */
    private function capacity(Tenant $tenant): array
    {
        $rows = [];
        foreach (self::METERS as $key => $label) {
            try {
                $hard = $this->quota->hardLimit($tenant, $key);
                $soft = $this->quota->softLimit($tenant, $key);
                if ($hard === null && $soft === null) {
                    continue; // unlimited / not constrained -> don't clutter the view
                }

                $usage = $key === 'active_staff'
                    ? Membership::query()->where('tenant_id', $tenant->id)->where('status', 'active')->count()
                    : $this->quota->currentUsage($tenant, $key);

                $limit = $hard ?? $soft;
                $percent = $limit ? min(100, (int) round($usage / max(1, $limit) * 100)) : 0;
                $status = match (true) {
                    $hard !== null && $usage >= $hard => 'full',
                    $soft !== null && $usage >= $soft => 'warning',
                    default => 'ok',
                };

                $rows[] = compact('label', 'usage', 'percent', 'status') + ['limit' => $limit, 'meter' => $key];
            } catch (\Throwable) {
                continue;
            }
        }

        return $rows;
    }

    private function moduleSummary(Tenant $tenant): array
    {
        try {
            $c = $this->modules->forTenant($tenant)['counts'];

            return ['active' => $c['active'], 'coming_soon' => $c['included_pending'], 'available' => $c['optional'] + $c['upgrade_required']];
        } catch (\Throwable) {
            return ['active' => 0, 'coming_soon' => 0, 'available' => 0];
        }
    }

    private function onboardingSummary(Tenant $tenant): array
    {
        try {
            $p = $this->onboarding->progress($tenant);

            return ['percent' => $p['percent'], 'complete' => $p['complete'], 'done' => $p['done'], 'total' => $p['total']];
        } catch (\Throwable) {
            return ['percent' => 0, 'complete' => false, 'done' => 0, 'total' => 0];
        }
    }

    /** @return Collection<int, AuditEvent> */
    private function activity(Tenant $tenant)
    {
        try {
            return AuditEvent::query()
                ->where('tenant_id', $tenant->id)
                ->with('actor')
                ->latest('occurred_at')
                ->limit(8)
                ->get();
        } catch (\Throwable) {
            return collect();
        }
    }
}
