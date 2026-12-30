<?php

declare(strict_types=1);

namespace App\Domain\Commercial;

use App\Domain\Access\Audit;
use App\Domain\Billing\Models\BillingInvoice;
use App\Domain\Billing\SubscriptionBilling;
use App\Domain\Commercial\Exceptions\SubscriptionAdminException;
use App\Domain\Commercial\Models\PlanVersion;
use App\Domain\Commercial\Models\Subscription;
use App\Domain\Tenancy\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Carbon;

/**
 * Administrative subscription operations (brief §11). Plan changes, grace
 * extensions and state transitions are all reversible, audited actions. Invoices
 * are generated open — never marked paid without verified payment (§11).
 */
class SubscriptionAdminService
{
    /** State machine the admin may drive directly (billing verifies real payment). */
    public const STATES = ['trial', 'active', 'grace', 'restricted', 'suspended', 'canceled', 'expired'];

    public function __construct(
        private readonly TenantContext $context,
        private readonly SubscriptionBilling $billing,
    ) {}

    public function changePlan(Subscription $subscription, PlanVersion $target, ?string $reason = null): Subscription
    {
        $from = $subscription->plan_version_id;

        $this->onTenant($subscription, function () use ($subscription, $target) {
            $subscription->update(['plan_version_id' => $target->id]);
        });

        Audit::record('platform.subscription.plan_changed', $subscription->tenant_id, 'subscription', (string) $subscription->id, $reason, [
            'from_plan_version_id' => $from,
            'to_plan_version_id' => $target->id,
        ]);

        return $subscription->refresh();
    }

    public function extendGrace(Subscription $subscription, int $days, ?string $reason = null): Subscription
    {
        if ($days < 1 || $days > 365) {
            throw new SubscriptionAdminException('Grace extension must be between 1 and 365 days.');
        }

        $base = $subscription->current_period_end && $subscription->current_period_end->isFuture()
            ? $subscription->current_period_end
            : Carbon::now();

        $this->onTenant($subscription, function () use ($subscription, $base, $days) {
            $subscription->update([
                'state' => 'grace',
                'current_period_end' => $base->copy()->addDays($days),
            ]);
        });

        Audit::record('platform.subscription.grace_extended', $subscription->tenant_id, 'subscription', (string) $subscription->id, $reason, [
            'days' => $days,
        ]);

        return $subscription->refresh();
    }

    public function transition(Subscription $subscription, string $state, ?string $reason = null): Subscription
    {
        if (! in_array($state, self::STATES, true)) {
            throw new SubscriptionAdminException("Unknown subscription state: {$state}.");
        }
        $from = $subscription->state;

        $this->onTenant($subscription, fn () => $subscription->update(['state' => $state]));

        Audit::record('platform.subscription.state_changed', $subscription->tenant_id, 'subscription', (string) $subscription->id, $reason, [
            'from' => $from,
            'to' => $state,
        ]);

        return $subscription->refresh();
    }

    /** Generate an OPEN subscription invoice for the current plan version (never paid here). */
    public function generateInvoice(Subscription $subscription, ?string $reason = null): BillingInvoice
    {
        $tenant = Tenant::findOrFail($subscription->tenant_id);
        $version = $subscription->planVersion;
        if ($version === null) {
            throw new SubscriptionAdminException('Subscription has no plan version to invoice.');
        }

        $invoice = $this->billing->createInvoice($tenant, $version);

        Audit::record('platform.subscription.invoice_generated', $subscription->tenant_id, 'billing_invoice', (string) $invoice->id, $reason, [
            'invoice_no' => $invoice->invoice_no,
            'amount_minor' => $invoice->amount_minor,
        ]);

        return $invoice;
    }

    private function onTenant(Subscription $subscription, callable $fn): void
    {
        $tenant = Tenant::findOrFail($subscription->tenant_id);
        $this->context->withTenant($tenant, $fn);
    }
}
