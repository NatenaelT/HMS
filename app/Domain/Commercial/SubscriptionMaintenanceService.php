<?php

declare(strict_types=1);

namespace App\Domain\Commercial;

use App\Domain\Billing\Models\BillingInvoice;
use App\Domain\Billing\SubscriptionBilling;
use App\Domain\Commercial\Models\Subscription;
use App\Domain\Commercial\Models\SubscriptionReminder;
use App\Domain\Notifications\NotificationService;
use App\Domain\Tenancy\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Carbon;

/**
 * Scheduled subscription lifecycle automation (spec §17, §18, §34).
 *
 * Moves due subscriptions through the guarded state machine (active → grace →
 * expired; trial → expired per policy), emits configurable renewal reminders
 * exactly once per period/lead-time, and raises renewal invoices. Historical data
 * is never deleted; expiry only restricts entitlement via state.
 */
final class SubscriptionMaintenanceService
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly SubscriptionLifecycle $lifecycle,
        private readonly SubscriptionBilling $billing,
        private readonly NotificationService $notifications,
    ) {}

    /**
     * Transition subscriptions whose period/trial has elapsed.
     *
     * @return array{to_grace:int,to_expired:int,trials_expired:int}
     */
    public function sweepDue(?Carbon $now = null): array
    {
        $now = $now ?? now();
        $counts = ['to_grace' => 0, 'to_expired' => 0, 'trials_expired' => 0];

        Subscription::acrossTenants()
            ->whereIn('state', [SubscriptionLifecycle::TRIAL, SubscriptionLifecycle::ACTIVE, SubscriptionLifecycle::GRACE])
            ->with('planVersion')
            ->orderBy('id')
            ->chunkById(200, function ($subs) use ($now, &$counts) {
                foreach ($subs as $sub) {
                    $grace = (int) ($sub->planVersion->grace_days ?? 0);

                    if ($sub->state === SubscriptionLifecycle::TRIAL) {
                        if ($sub->trial_ends_at !== null && $now->greaterThan($sub->trial_ends_at)) {
                            $this->lifecycle->transition($sub, SubscriptionLifecycle::EXPIRED, 'trial elapsed');
                            $this->notify($sub->tenant_id, 'subscription.trial_expired', 'Your free trial has ended');
                            $counts['trials_expired']++;
                        }

                        continue;
                    }

                    $periodEnd = $sub->current_period_end;
                    if ($periodEnd === null) {
                        continue;
                    }
                    $graceEnd = $periodEnd->copy()->addDays($grace);

                    if ($sub->state === SubscriptionLifecycle::ACTIVE && $now->greaterThan($periodEnd)) {
                        if ($grace > 0 && $now->lessThanOrEqualTo($graceEnd)) {
                            $this->lifecycle->transition($sub, SubscriptionLifecycle::GRACE, 'period ended; grace started');
                            $this->notify($sub->tenant_id, 'subscription.grace', 'Your subscription is past due (grace period)');
                            $counts['to_grace']++;
                        } else {
                            $this->lifecycle->transition($sub, SubscriptionLifecycle::EXPIRED, 'period ended');
                            $this->notify($sub->tenant_id, 'subscription.expired', 'Your subscription has expired');
                            $counts['to_expired']++;
                        }
                    } elseif ($sub->state === SubscriptionLifecycle::GRACE && $now->greaterThan($graceEnd)) {
                        $this->lifecycle->transition($sub, SubscriptionLifecycle::EXPIRED, 'grace period ended');
                        $this->notify($sub->tenant_id, 'subscription.expired', 'Your subscription has expired');
                        $counts['to_expired']++;
                    }
                }
            });

        return $counts;
    }

    /**
     * Send renewal reminders at the configured lead times, once per period end.
     *
     * @param  list<int>|null  $intervals
     */
    public function generateRenewalReminders(?array $intervals = null, ?Carbon $now = null): int
    {
        $now = $now ?? now();
        $intervals = $intervals ?? (array) config('betanor.renewal_reminder_days', [30, 14, 7, 3, 1]);
        $sent = 0;

        Subscription::acrossTenants()
            ->whereIn('state', [SubscriptionLifecycle::ACTIVE, SubscriptionLifecycle::GRACE])
            ->whereNotNull('current_period_end')
            ->orderBy('id')
            ->chunkById(200, function ($subs) use ($now, $intervals, &$sent) {
                foreach ($subs as $sub) {
                    foreach ($intervals as $days) {
                        $days = (int) $days;
                        $target = $sub->current_period_end->copy()->subDays($days);

                        if ($now->toDateString() !== $target->toDateString()) {
                            continue;
                        }

                        if ($this->recordReminder($sub, $days)) {
                            $this->notify(
                                $sub->tenant_id,
                                'subscription.renewal_due',
                                "Your subscription renews in {$days} day(s)",
                                ['days_before' => $days, 'renews_at' => $sub->current_period_end->toDateString()],
                            );
                            $sent++;
                        }
                    }
                }
            });

        return $sent;
    }

    /** Raise an OPEN renewal invoice for the subscription's current plan version (§17). */
    public function createRenewalInvoice(Subscription $subscription): BillingInvoice
    {
        $tenant = Tenant::findOrFail($subscription->tenant_id);
        $version = $subscription->planVersion;

        return $this->billing->createInvoice($tenant, $version);
    }

    /** Idempotently record that a reminder fired; returns true only on first write. */
    private function recordReminder(Subscription $sub, int $days): bool
    {
        $tenant = Tenant::findOrFail($sub->tenant_id);

        return (bool) $this->context->withTenant($tenant, function () use ($sub, $days) {
            $reminder = SubscriptionReminder::firstOrCreate(
                ['subscription_id' => $sub->id, 'period_end' => $sub->current_period_end, 'days_before' => $days],
                ['sent_at' => now()],
            );

            return $reminder->wasRecentlyCreated;
        });
    }

    private function notify(int $tenantId, string $type, string $title, array $opts = []): void
    {
        try {
            $tenant = Tenant::find($tenantId);
            if ($tenant !== null) {
                $this->notifications->notifyTenantMembers($tenant, $type, $title, $opts);
            }
        } catch (\Throwable) {
            // Reminders/notices are best-effort; never block the sweep.
        }
    }
}
