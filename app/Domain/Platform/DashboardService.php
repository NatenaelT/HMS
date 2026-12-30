<?php

declare(strict_types=1);

namespace App\Domain\Platform;

use App\Domain\Access\Models\AuditEvent;
use App\Domain\Billing\Models\BillingInvoice;
use App\Domain\Billing\Models\PaymentAttempt;
use App\Domain\Commercial\Models\Subscription;
use App\Domain\Registry\Models\DeviceEnrollment;
use App\Domain\Registry\Models\Domain;
use App\Domain\Registry\Models\EdgeSite;
use App\Domain\Registry\Models\ErpModule;
use App\Domain\Tenancy\Models\Tenant;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * Aggregates the platform dashboard metrics (brief §6) entirely from the
 * database — no hardcoded figures. Money is kept in integer minor units; MRR is
 * each entitled subscription's contracted price normalised to a monthly basis.
 */
class DashboardService
{
    /**
     * @param  array<string, mixed>  $filters  state, plan, activity_days
     * @return array<string, mixed>
     */
    public function metrics(array $filters = []): array
    {
        $tenantsByStatus = Tenant::query()
            ->selectRaw('status, COUNT(*) as c')->groupBy('status')->pluck('c', 'status');

        $subs = Subscription::acrossTenants()->with('planVersion.plan')->get();
        $subsByState = $subs->groupBy('state')->map->count();

        $entitled = $subs->filter(fn (Subscription $s) => $s->isEntitled());
        $mrrMinor = $entitled->sum(fn (Subscription $s) => $this->monthlyEquivalentMinor($s));

        $now = Carbon::now();
        $expiringSoon = $entitled->filter(fn (Subscription $s) => $s->current_period_end !== null
            && $s->current_period_end->between($now, $now->copy()->addDays(30)))->count();

        $invoicesByStatus = BillingInvoice::acrossTenants()
            ->selectRaw('status, COUNT(*) c, COALESCE(SUM(amount_minor),0) amt')
            ->groupBy('status')->get()->keyBy('status');

        $verifiedPayments = PaymentAttempt::acrossTenants()
            ->whereIn('status', ['verified', 'success'])->count();

        $activityDays = (int) ($filters['activity_days'] ?? 14);
        $activity = AuditEvent::query()
            ->when($activityDays > 0, fn ($q) => $q->where('occurred_at', '>=', $now->copy()->subDays($activityDays)))
            ->orderByDesc('occurred_at')->limit(12)->get();

        // Drill-down: tenants with their current subscription state (filterable).
        $subByTenant = $subs->sortByDesc('id')->unique('tenant_id')->keyBy('tenant_id');
        $tenantRows = Tenant::query()->orderBy('name')->get()->map(function (Tenant $t) use ($subByTenant) {
            $sub = $subByTenant->get($t->id);

            return [
                'tenant' => $t,
                'subscription_state' => $sub?->state,
                'plan' => $sub?->planVersion?->plan?->name,
                'expires_at' => $sub?->current_period_end,
            ];
        });
        if ($stateFilter = ($filters['state'] ?? null)) {
            $tenantRows = $tenantRows->filter(fn ($r) => $r['subscription_state'] === $stateFilter)->values();
        }

        return [
            'tenant_total' => Tenant::count(),
            'tenants_by_status' => $tenantsByStatus,
            'subs_by_state' => $subsByState,
            'active_subscriptions' => $entitled->count(),
            'trial_subscriptions' => $subsByState['trial'] ?? 0,
            'expiring_soon' => $expiringSoon,
            'mrr_minor' => $mrrMinor,
            'arr_minor' => $mrrMinor * 12,
            'currency' => $entitled->first()?->planVersion?->currency ?? 'ETB',
            'invoices_outstanding' => (int) ($invoicesByStatus['open']->c ?? 0),
            'invoices_outstanding_minor' => (int) ($invoicesByStatus['open']->amt ?? 0),
            'invoices_paid' => (int) ($invoicesByStatus['paid']->c ?? 0),
            'verified_payments' => $verifiedPayments,
            'modules_total' => ErpModule::count(),
            'modules_implemented' => ErpModule::where('implementation_status', 'implemented')->count(),
            'modules_commercial' => ErpModule::whereNotNull('feature_key')
                ->where('availability_status', 'available')
                ->where('implementation_status', 'implemented')->count(),
            'devices_total' => DeviceEnrollment::acrossTenants()->count(),
            'edge_sites' => EdgeSite::acrossTenants()->count(),
            'domains_by_status' => Domain::query()->where('type', 'tenant')
                ->selectRaw('status, COUNT(*) c')->groupBy('status')->pluck('c', 'status'),
            'subscription_distribution' => $entitled
                ->groupBy(fn (Subscription $s) => $s->planVersion?->plan?->name ?? 'Unassigned')
                ->map->count(),
            'recent_activity' => $activity,
            'tenant_rows' => $tenantRows,
            'heartbeat_at' => Cache::get((string) config('betanor.heartbeat_cache_key', 'betanor:scheduler:heartbeat')),
        ];
    }

    private function monthlyEquivalentMinor(Subscription $s): int
    {
        $version = $s->planVersion;
        if ($version === null) {
            return 0;
        }

        return match ($version->billing_period) {
            'annual' => (int) round(($version->annual_price_minor ?? $version->price_minor * 12) / 12),
            'quarterly' => (int) round(($version->quarterly_price_minor ?? $version->price_minor * 3) / 3),
            default => (int) $version->price_minor,
        };
    }
}
