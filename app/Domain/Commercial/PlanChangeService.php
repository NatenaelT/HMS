<?php

declare(strict_types=1);

namespace App\Domain\Commercial;

use App\Domain\Access\Audit;
use App\Domain\Billing\Models\BillingInvoice;
use App\Domain\Commercial\Exceptions\CheckoutException;
use App\Domain\Commercial\Models\PlanVersion;
use App\Domain\Commercial\Models\ScheduledPlanChange;
use App\Domain\Commercial\Models\Subscription;
use App\Domain\Tenancy\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Package upgrades and downgrades (spec §19, §20).
 *
 * Upgrades are prorated and activate only after verified payment (a zero-charge
 * upgrade applies immediately). Downgrades are validated against current usage —
 * they never delete data — and take effect at the end of the paid period.
 */
final class PlanChangeService
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly ProrationCalculator $proration,
        private readonly QuotaService $quota,
        private readonly SubscriptionAdminService $admin,
    ) {}

    /** @return array{direction:string,proration_minor:int,violations:array<int,array<string,mixed>>,breakdown:array<string,mixed>} */
    public function preview(Subscription $subscription, PlanVersion $target, string $cycle = 'monthly'): array
    {
        $current = $subscription->planVersion;
        $breakdown = $this->proration->compute($current, $target, $subscription->current_period_end, $cycle);
        $direction = $this->direction($current, $target, $cycle);

        return [
            'direction' => $direction,
            'proration_minor' => $breakdown['proration_minor'],
            'violations' => $direction === 'downgrade' ? $this->downgradeViolations($subscription, $target) : [],
            'breakdown' => $breakdown,
        ];
    }

    /**
     * Begin an upgrade. Returns the open proration invoice to pay (plan activates
     * on verified payment), or null when the upgrade was applied immediately
     * because there was nothing to charge.
     */
    public function startUpgrade(Subscription $subscription, PlanVersion $target, string $cycle = 'monthly'): ?BillingInvoice
    {
        $current = $subscription->planVersion;
        $breakdown = $this->proration->compute($current, $target, $subscription->current_period_end, $cycle);
        $tenant = Tenant::findOrFail($subscription->tenant_id);

        if ($breakdown['proration_minor'] <= 0) {
            // Nothing to charge — apply the upgrade now (still audited).
            $this->admin->changePlan($subscription, $target, 'upgrade (no proration charge)');

            return null;
        }

        return $this->context->withTenant($tenant, fn () => BillingInvoice::create([
            'plan_version_id' => $target->id, // activation flips the plan on payment
            'invoice_no' => 'INV-'.$tenant->id.'-'.now()->format('ymdHis').'-'.Str::upper(Str::random(4)),
            'amount_minor' => $breakdown['proration_minor'],
            'currency' => $breakdown['currency'],
            'status' => 'open',
            'snapshot' => [
                'type' => 'upgrade_proration',
                'from_plan_version_id' => $current->id,
                'to_plan_version_id' => $target->id,
                'proration' => $breakdown,
                'captured_at' => now()->toIso8601String(),
            ],
        ]));
    }

    /** @return array<int,array<string,mixed>> empty when the downgrade is allowed */
    public function downgradeViolations(Subscription $subscription, PlanVersion $target): array
    {
        $tenant = Tenant::findOrFail($subscription->tenant_id);
        $target->loadMissing('limits.meter');
        $violations = [];

        foreach ($target->limits as $limit) {
            if ($limit->hard_limit === null) {
                continue; // unlimited in the target — no constraint
            }
            $meterKey = $limit->meter?->key;
            if ($meterKey === null) {
                continue;
            }
            $usage = $this->quota->currentUsage($tenant, $meterKey);
            if ($usage > (int) $limit->hard_limit) {
                $violations[] = [
                    'meter' => $meterKey,
                    'name' => $limit->meter?->name ?? $meterKey,
                    'usage' => $usage,
                    'target_limit' => (int) $limit->hard_limit,
                ];
            }
        }

        return $violations;
    }

    /** Schedule a downgrade for the end of the paid period (spec §20). */
    public function scheduleDowngrade(Subscription $subscription, PlanVersion $target, ?string $reason = null): ScheduledPlanChange
    {
        $violations = $this->downgradeViolations($subscription, $target);
        if ($violations !== []) {
            throw new CheckoutException('Current usage exceeds the target package. Reduce usage or choose a transition plan first.');
        }

        $tenant = Tenant::findOrFail($subscription->tenant_id);
        $effectiveAt = $subscription->current_period_end && $subscription->current_period_end->isFuture()
            ? $subscription->current_period_end
            : now();

        return $this->context->withTenant($tenant, function () use ($subscription, $target, $effectiveAt, $reason) {
            $change = ScheduledPlanChange::create([
                'subscription_id' => $subscription->id,
                'from_plan_version_id' => $subscription->plan_version_id,
                'to_plan_version_id' => $target->id,
                'direction' => 'downgrade',
                'effective_at' => $effectiveAt,
                'status' => ScheduledPlanChange::STATUS_PENDING,
                'reason' => $reason,
            ]);

            Audit::record('commercial.downgrade.scheduled', $subscription->tenant_id, 'scheduled_plan_change', (string) $change->id, $reason, [
                'to_plan_version_id' => $target->id,
                'effective_at' => $effectiveAt->toIso8601String(),
            ]);

            return $change;
        });
    }

    /** Apply scheduled changes whose effective date has arrived (called by the sweep). */
    public function applyDue(?Carbon $now = null): int
    {
        $now = $now ?? now();
        $applied = 0;

        ScheduledPlanChange::acrossTenants()
            ->where('status', ScheduledPlanChange::STATUS_PENDING)
            ->where('effective_at', '<=', $now)
            ->orderBy('id')
            ->chunkById(200, function ($changes) use (&$applied) {
                foreach ($changes as $change) {
                    // Resolve tenant-owned models explicitly (platform-mode sweep).
                    $subscription = Subscription::acrossTenants()->find($change->subscription_id);
                    $target = PlanVersion::find($change->to_plan_version_id);

                    if ($subscription === null || $target === null) {
                        continue;
                    }

                    $this->admin->changePlan($subscription, $target, 'scheduled '.$change->direction);
                    $change->update(['status' => ScheduledPlanChange::STATUS_APPLIED, 'applied_at' => now()]);
                    $applied++;
                }
            });

        return $applied;
    }

    private function direction(PlanVersion $current, PlanVersion $target, string $cycle): string
    {
        $currentPrice = (int) $current->price_minor;
        $targetPrice = (int) $target->price_minor;

        return match (true) {
            $targetPrice > $currentPrice => 'upgrade',
            $targetPrice < $currentPrice => 'downgrade',
            default => 'lateral',
        };
    }
}
