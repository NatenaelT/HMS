<?php

declare(strict_types=1);

namespace App\Domain\Commercial;

use App\Domain\Access\Audit;
use App\Domain\Billing\Models\BillingInvoice;
use App\Domain\Commercial\Exceptions\AddonException;
use App\Domain\Commercial\Models\Addon;
use App\Domain\Commercial\Models\Subscription;
use App\Domain\Commercial\Models\TenantAddon;
use App\Domain\Tenancy\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Tenant add-on lifecycle (spec §21): purchase -> pay -> entitlement, then
 * quantity change, renewal and cancellation. Entitlement is NEVER granted by
 * purchase alone; it goes live only when the add-on's invoice is paid
 * (activation is idempotent under a row lock). Price/frequency/entitlement keys
 * are snapshotted at purchase, so catalogue edits never re-price a live add-on.
 *
 * All work runs inside the target tenant's context so the fail-closed tenant
 * scope applies to every read and write (defense-in-depth).
 */
final class AddonLifecycleService
{
    public function __construct(private readonly TenantContext $context) {}

    /**
     * Raise an add-on purchase: snapshot price/keys, create an open invoice and
     * a pending_payment add-on linked to it. Returns both. No entitlement yet.
     *
     * @return array{tenant_addon: TenantAddon, invoice: BillingInvoice}
     */
    public function purchase(Tenant $tenant, Addon $addon, int $quantity = 1): array
    {
        if ($quantity < 1) {
            throw new AddonException('Quantity must be at least 1.');
        }
        if (! $addon->is_active) {
            throw new AddonException('This add-on is not available for purchase.');
        }

        return $this->context->withTenant($tenant, function () use ($tenant, $addon, $quantity) {
            $subscription = $this->activeSubscription($tenant);
            if ($subscription === null) {
                throw new AddonException('An active subscription is required before purchasing add-ons.');
            }

            // Add-on may be restricted to specific packages (addon_plan pivot).
            if (! $addon->appliesToAllPackages()
                && ! $addon->plans()->where('plans.id', $subscription->planVersion->plan_id)->exists()) {
                throw new AddonException('This add-on is not available for your current package.');
            }

            $amountMinor = $addon->price_minor * $quantity;

            return DB::transaction(function () use ($tenant, $addon, $quantity, $subscription, $amountMinor) {
                $invoice = BillingInvoice::create([
                    'plan_version_id' => $subscription->plan_version_id,
                    'invoice_no' => 'ADD-'.$tenant->id.'-'.now()->format('ymdHis').'-'.Str::upper(Str::random(4)),
                    'amount_minor' => $amountMinor,
                    'currency' => $addon->currency,
                    'status' => 'open',
                    'snapshot' => [
                        'kind' => 'addon',
                        'addon_id' => $addon->id,
                        'addon_code' => $addon->code,
                        'quantity' => $quantity,
                        'unit_price_minor' => $addon->price_minor,
                        'currency' => $addon->currency,
                        'billing_frequency' => $addon->billing_frequency,
                        'captured_at' => now()->toIso8601String(),
                    ],
                ]);

                $tenantAddon = TenantAddon::create([
                    'addon_id' => $addon->id,
                    'subscription_id' => $subscription->id,
                    'billing_invoice_id' => $invoice->id,
                    'state' => 'pending_payment',
                    'quantity' => $quantity,
                    'unit_price_minor' => $addon->price_minor,
                    'currency' => $addon->currency,
                    'billing_frequency' => $addon->billing_frequency,
                    'feature_key' => $addon->feature_key,
                    'capacity_meter_key' => $addon->capacity_meter_key,
                ]);

                Audit::record(
                    action: 'addon.purchased',
                    tenantId: $tenant->id,
                    resourceType: 'tenant_addon',
                    resourceId: (string) $tenantAddon->id,
                    changes: ['addon' => $addon->code, 'quantity' => $quantity, 'amount_minor' => $amountMinor],
                );

                return ['tenant_addon' => $tenantAddon, 'invoice' => $invoice];
            });
        });
    }

    /**
     * Activate the add-on whose invoice has been paid. Idempotent: a replayed
     * call (duplicate webhook / retry) has no second effect. Returns true only
     * on the transition that first grants entitlement.
     */
    public function activateForInvoice(Tenant $tenant, BillingInvoice $invoice): bool
    {
        return (bool) $this->context->withTenant($tenant, fn () => DB::transaction(function () use ($invoice) {
            $addon = TenantAddon::query()
                ->where('billing_invoice_id', $invoice->id)
                ->lockForUpdate()
                ->first();

            if ($addon === null || $addon->state === 'active') {
                return false; // nothing pending to activate, or already granted
            }
            if ($addon->state !== 'pending_payment') {
                return false; // canceled/expired never re-activate here
            }

            $addon->update([
                'state' => 'active',
                'activated_at' => now(),
                'current_period_end' => $this->nextPeriodEnd($addon->billing_frequency),
            ]);

            Audit::record(
                action: 'addon.activated',
                tenantId: $addon->tenant_id,
                resourceType: 'tenant_addon',
                resourceId: (string) $addon->id,
                changes: ['addon_id' => $addon->addon_id, 'quantity' => $addon->quantity],
            );

            return true;
        }));
    }

    /** Change quantity on a live add-on (effective immediately). */
    public function changeQuantity(Tenant $tenant, TenantAddon $addon, int $quantity): TenantAddon
    {
        if ($quantity < 1) {
            throw new AddonException('Quantity must be at least 1.');
        }

        return $this->context->withTenant($tenant, function () use ($addon, $quantity) {
            if (! $addon->isActive()) {
                throw new AddonException('Only an active add-on can change quantity.');
            }

            $previous = $addon->quantity;
            $addon->update(['quantity' => $quantity]);

            Audit::record(
                action: 'addon.quantity_changed',
                tenantId: $addon->tenant_id,
                resourceType: 'tenant_addon',
                resourceId: (string) $addon->id,
                changes: ['from' => $previous, 'to' => $quantity],
            );

            return $addon->refresh();
        });
    }

    /** Extend an active add-on by one billing period (renewal). */
    public function renew(Tenant $tenant, TenantAddon $addon): TenantAddon
    {
        return $this->context->withTenant($tenant, function () use ($addon) {
            if (! $addon->isActive()) {
                throw new AddonException('Only an active add-on can be renewed.');
            }
            if ($addon->billing_frequency === 'one_time') {
                throw new AddonException('A one-time add-on does not renew.');
            }

            $base = $addon->current_period_end && $addon->current_period_end->isFuture()
                ? $addon->current_period_end
                : Carbon::now();

            $addon->update(['current_period_end' => $this->nextPeriodEnd($addon->billing_frequency, $base)]);

            Audit::record(
                action: 'addon.renewed',
                tenantId: $addon->tenant_id,
                resourceType: 'tenant_addon',
                resourceId: (string) $addon->id,
                changes: ['current_period_end' => $addon->current_period_end?->toIso8601String()],
            );

            return $addon->refresh();
        });
    }

    /** Cancel an add-on; entitlement stops at once (QuotaService ignores it). */
    public function cancel(Tenant $tenant, TenantAddon $addon, ?string $reason = null): TenantAddon
    {
        return $this->context->withTenant($tenant, function () use ($addon, $reason) {
            if (in_array($addon->state, ['canceled', 'expired'], true)) {
                return $addon; // already terminal — idempotent
            }

            $addon->update([
                'state' => 'canceled',
                'canceled_at' => now(),
                'cancel_reason' => $reason,
            ]);

            Audit::record(
                action: 'addon.canceled',
                tenantId: $addon->tenant_id,
                resourceType: 'tenant_addon',
                resourceId: (string) $addon->id,
                reason: $reason,
            );

            return $addon->refresh();
        });
    }

    private function activeSubscription(Tenant $tenant): ?Subscription
    {
        return Subscription::query()
            ->whereIn('state', Subscription::ACTIVE_STATES)
            ->with('planVersion')
            ->latest('id')
            ->first();
    }

    private function nextPeriodEnd(string $frequency, ?Carbon $from = null): ?Carbon
    {
        $base = ($from ?? Carbon::now())->copy();

        return match ($frequency) {
            'one_time' => null,
            'annual' => $base->addYear(),
            'quarterly' => $base->addMonths(3),
            default => $base->addMonth(),
        };
    }
}
