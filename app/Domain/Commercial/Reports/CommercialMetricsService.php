<?php

declare(strict_types=1);

namespace App\Domain\Commercial\Reports;

use App\Domain\Billing\Models\BillingInvoice;
use App\Domain\Billing\Models\SubscriptionReceipt;
use App\Domain\Commercial\Models\Subscription;
use App\Domain\Commercial\Models\TenantAddon;
use Carbon\CarbonImmutable;

/**
 * Platform billing dashboard metrics (spec §30). Every figure is derived from
 * VERIFIED records only — issued receipts and paid invoices — never from
 * unconfirmed attempts, so the dashboard reconciles to money actually taken.
 *
 * Metric definitions (documented, in integer minor units):
 *  - collected:   sum of issued receipts within the window (verified revenue).
 *  - outstanding: sum of open/unpaid invoice amounts (not yet collected).
 *  - mrr:         sum over ACTIVE/TRIAL/GRACE subscriptions of the plan price
 *                 normalised to one month (monthly=price, quarterly=price/3,
 *                 annual=price/12). arr = mrr * 12.
 *  - churn:       subscriptions moved to canceled/expired within the window.
 */
final class CommercialMetricsService
{
    /** @return array<string, mixed> */
    public function dashboard(?CarbonImmutable $from = null, ?CarbonImmutable $to = null): array
    {
        $to ??= CarbonImmutable::now();
        $from ??= $to->subMonth();

        $activeStates = Subscription::ACTIVE_STATES;

        $subscriptions = Subscription::acrossTenants()
            ->whereIn('state', $activeStates)
            ->with('planVersion.plan')
            ->get();

        $mrr = 0;
        $byPackage = [];
        foreach ($subscriptions as $sub) {
            $version = $sub->planVersion;
            if ($version === null) {
                continue;
            }
            $monthly = $this->monthlyMinor((int) $version->price_minor, (string) $version->billing_period);
            $mrr += $monthly;
            $planName = $version->plan?->name ?? 'Unknown';
            $byPackage[$planName] = ($byPackage[$planName] ?? 0) + $monthly;
        }

        $collected = (int) SubscriptionReceipt::acrossTenants()
            ->whereBetween('issued_at', [$from, $to])
            ->sum('amount_minor');

        $outstanding = (int) BillingInvoice::acrossTenants()
            ->whereIn('status', ['open', 'pending'])
            ->sum('amount_minor');

        $churned = Subscription::acrossTenants()
            ->whereIn('state', ['canceled', 'expired'])
            ->whereBetween('state_changed_at', [$from, $to])
            ->count();

        $addonMrr = (int) TenantAddon::acrossTenants()
            ->whereIn('state', TenantAddon::ACTIVE_STATES)
            ->get()
            ->sum(fn (TenantAddon $a) => $this->monthlyMinor($a->unit_price_minor * $a->quantity, $a->billing_frequency));

        return [
            'window' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'collected_minor' => $collected,
            'outstanding_minor' => $outstanding,
            'mrr_minor' => $mrr,
            'arr_minor' => $mrr * 12,
            'addon_mrr_minor' => $addonMrr,
            'active_subscriptions' => $subscriptions->whereIn('state', ['active', 'grace'])->count(),
            'trials' => $subscriptions->where('state', 'trial')->count(),
            'churned_in_window' => $churned,
            'revenue_by_package' => $byPackage,
        ];
    }

    /** Normalise a period price to one month (integer minor units). */
    private function monthlyMinor(int $priceMinor, string $period): int
    {
        return match ($period) {
            'annual' => intdiv($priceMinor, 12),
            'quarterly' => intdiv($priceMinor, 3),
            'one_time' => 0, // one-time charges are not recurring revenue
            default => $priceMinor,
        };
    }
}
