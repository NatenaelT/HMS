<?php

declare(strict_types=1);

namespace App\Domain\Commercial;

use App\Domain\Access\Audit;
use App\Domain\Commercial\Exceptions\SubscriptionAdminException;
use App\Domain\Commercial\Models\Subscription;
use App\Domain\Tenancy\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/**
 * Guarded subscription state machine (spec §16).
 *
 * Betanor subscriptions move through a controlled lifecycle. Transitions are the
 * ONLY way the state changes: each is validated against {@see self::ALLOWED},
 * applied atomically with transition timestamps, and written to the append-only
 * audit log. Arbitrary jumps (e.g. archived -> active) are rejected, so no state
 * change happens without business validation + an audit record.
 *
 * States:
 *   pending_registration  self-service account created, no package chosen yet
 *   pending_payment       package chosen, awaiting verified payment
 *   trial                 time-boxed full/partial entitlement, no payment
 *   active                paid and current
 *   grace                 past due, still entitled (configurable grace window)
 *   restricted            past grace, read-only / renewal-only
 *   suspended             administratively halted
 *   expired               period ended, not renewed
 *   canceled              customer/admin ended the subscription
 *   archived              terminal record, retained for history
 */
final class SubscriptionLifecycle
{
    public const PENDING_REGISTRATION = 'pending_registration';

    public const PENDING_PAYMENT = 'pending_payment';

    public const TRIAL = 'trial';

    public const ACTIVE = 'active';

    public const GRACE = 'grace';

    public const RESTRICTED = 'restricted';

    public const SUSPENDED = 'suspended';

    public const EXPIRED = 'expired';

    public const CANCELED = 'canceled';

    public const ARCHIVED = 'archived';

    /** Every valid state. */
    public const STATES = [
        self::PENDING_REGISTRATION,
        self::PENDING_PAYMENT,
        self::TRIAL,
        self::ACTIVE,
        self::GRACE,
        self::RESTRICTED,
        self::SUSPENDED,
        self::EXPIRED,
        self::CANCELED,
        self::ARCHIVED,
    ];

    /** States that retain full tenant entitlement. */
    public const ENTITLED_STATES = [self::TRIAL, self::ACTIVE, self::GRACE];

    /** Terminal states — no outgoing transitions except re-subscription from canceled. */
    public const TERMINAL_STATES = [self::ARCHIVED];

    /**
     * Allowed transitions: from => [to, ...]. A no-op (state == target) is always
     * permitted so idempotent renewals and replays don't error.
     *
     * @var array<string, list<string>>
     */
    public const ALLOWED = [
        self::PENDING_REGISTRATION => [self::PENDING_PAYMENT, self::TRIAL, self::CANCELED],
        self::PENDING_PAYMENT => [self::ACTIVE, self::TRIAL, self::EXPIRED, self::CANCELED],
        self::TRIAL => [self::ACTIVE, self::PENDING_PAYMENT, self::EXPIRED, self::SUSPENDED, self::CANCELED],
        self::ACTIVE => [self::GRACE, self::RESTRICTED, self::SUSPENDED, self::EXPIRED, self::CANCELED],
        self::GRACE => [self::ACTIVE, self::RESTRICTED, self::SUSPENDED, self::EXPIRED, self::CANCELED],
        self::RESTRICTED => [self::ACTIVE, self::GRACE, self::SUSPENDED, self::EXPIRED, self::CANCELED],
        self::SUSPENDED => [self::ACTIVE, self::RESTRICTED, self::EXPIRED, self::CANCELED],
        self::EXPIRED => [self::ACTIVE, self::GRACE, self::CANCELED, self::ARCHIVED],
        self::CANCELED => [self::ACTIVE, self::ARCHIVED],
        self::ARCHIVED => [],
    ];

    public function __construct(
        private readonly TenantContext $context,
    ) {}

    public function canTransition(string $from, string $to): bool
    {
        if (! in_array($to, self::STATES, true)) {
            return false;
        }

        if ($from === $to) {
            return true;
        }

        return in_array($to, self::ALLOWED[$from] ?? [], true);
    }

    /**
     * Drive a subscription to a new state. Validates the transition, stamps the
     * change atomically and records an audit event. Returns the fresh model.
     *
     * @param  array<string, mixed>  $changes  extra audit context
     */
    public function transition(Subscription $subscription, string $to, ?string $reason = null, array $changes = []): Subscription
    {
        if (! in_array($to, self::STATES, true)) {
            throw new SubscriptionAdminException("Unknown subscription state: {$to}.");
        }

        $from = (string) $subscription->state;

        if (! $this->canTransition($from, $to)) {
            throw new SubscriptionAdminException("Illegal subscription transition: {$from} -> {$to}.");
        }

        if ($from === $to) {
            return $subscription->refresh();
        }

        $tenant = Tenant::findOrFail($subscription->tenant_id);

        $this->context->withTenant($tenant, function () use ($subscription, $to) {
            DB::transaction(function () use ($subscription, $to) {
                $attributes = [
                    'state' => $to,
                    'state_changed_at' => now(),
                ];

                if ($to === self::ACTIVE && $subscription->activated_at === null) {
                    $attributes['activated_at'] = now();
                }

                if ($to === self::CANCELED) {
                    $attributes['canceled_at'] = now();
                }

                $subscription->update($attributes);
            });
        });

        Audit::record(
            action: 'platform.subscription.state_changed',
            tenantId: $subscription->tenant_id,
            resourceType: 'subscription',
            resourceId: (string) $subscription->id,
            reason: $reason,
            changes: array_merge(['from' => $from, 'to' => $to], $changes),
        );

        return $subscription->refresh();
    }
}
