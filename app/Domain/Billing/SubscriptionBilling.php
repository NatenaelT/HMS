<?php

declare(strict_types=1);

namespace App\Domain\Billing;

use App\Domain\Access\Audit;
use App\Domain\Billing\Contracts\PaymentGateway;
use App\Domain\Billing\Models\BillingInvoice;
use App\Domain\Billing\Models\EntitlementLease;
use App\Domain\Billing\Models\PaymentAttempt;
use App\Domain\Billing\Models\ProviderEvent;
use App\Domain\Billing\Models\SubscriptionReceipt;
use App\Domain\Commercial\AddonLifecycleService;
use App\Domain\Commercial\Models\PlanVersion;
use App\Domain\Commercial\Models\Subscription;
use App\Domain\Tenancy\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Betanor subscription billing workflow (SRS §6.7, BIL-01..07, AT-16/AT-06):
 *   invoice (server-priced snapshot) -> hosted checkout (unique tx_ref)
 *   -> authenticated webhook -> SERVER-SIDE verification
 *   -> compare status/amount/currency/invoice -> atomic, idempotent activation.
 *
 * Browser return is never proof of payment. Duplicate/forged/wrong-amount
 * events never produce a second activation or a false "paid".
 */
final class SubscriptionBilling
{
    public function __construct(
        private readonly PaymentGateway $gateway,
        private readonly TenantContext $context,
        private readonly AddonLifecycleService $addons,
    ) {}

    /** Server-priced invoice with an immutable snapshot of plan terms (BIL-01). */
    public function createInvoice(Tenant $tenant, PlanVersion $planVersion): BillingInvoice
    {
        return $this->context->withTenant($tenant, fn () => BillingInvoice::create([
            'plan_version_id' => $planVersion->id,
            'invoice_no' => 'INV-'.$tenant->id.'-'.now()->format('ymdHis').'-'.Str::upper(Str::random(4)),
            'amount_minor' => $planVersion->price_minor,
            'currency' => $planVersion->currency,
            'status' => 'open',
            'snapshot' => [
                'plan_id' => $planVersion->plan_id,
                'plan_version_id' => $planVersion->id,
                'version' => $planVersion->version,
                'price_minor' => $planVersion->price_minor,
                'currency' => $planVersion->currency,
                'billing_period' => $planVersion->billing_period,
                'captured_at' => now()->toIso8601String(),
            ],
        ]));
    }

    /** Open a hosted checkout attempt with a unique tx_ref (BIL-01/02). */
    public function startCheckout(BillingInvoice $invoice, ?string $callbackUrl = null, ?string $returnUrl = null): PaymentAttempt
    {
        $tenant = Tenant::findOrFail($invoice->tenant_id);

        return $this->context->withTenant($tenant, function () use ($invoice, $callbackUrl, $returnUrl) {
            $attempt = PaymentAttempt::create([
                'billing_invoice_id' => $invoice->id,
                'tx_ref' => 'betanor-'.$invoice->id.'-'.Str::lower(Str::random(12)),
                'amount_minor' => $invoice->amount_minor,  // amount comes from the stored invoice
                'currency' => $invoice->currency,
                'status' => 'initiated',
            ]);

            $result = $this->gateway->initialize(
                $attempt,
                $callbackUrl ?? url('/api/billing/chapa/webhook'),
                $returnUrl ?? url('/billing/return/'.$attempt->tx_ref),
            );

            $attempt->update(['status' => 'pending', 'checkout_url' => $result->checkoutUrl]);

            return $attempt->refresh();
        });
    }

    /**
     * Ingest a webhook: validate signature, persist durably (dedup by event id),
     * then verify server-side. Invalid signatures are recorded but never applied
     * (BIL-03, AT-06 "invalid signature rejected").
     */
    public function ingestWebhook(string $rawBody, ?string $signatureHeader): ProviderEvent
    {
        $payload = json_decode($rawBody, true) ?: [];
        $txRef = (string) ($payload['tx_ref'] ?? '');
        $eventId = (string) ($payload['event_id'] ?? ($txRef !== '' ? 'evt-'.$txRef : Str::uuid()->toString()));
        $signatureValid = $this->gateway->verifySignature($rawBody, $signatureHeader);

        // Dedupe: one provider event id is ingested once (replay-safe).
        $event = ProviderEvent::firstOrCreate(
            ['provider' => 'chapa', 'event_id' => $eventId],
            [
                'tx_ref' => $txRef ?: null,
                'signature_valid' => $signatureValid,
                'processed' => false,
                'payload' => $payload,
                'received_at' => now(),
            ],
        );

        if (! $signatureValid) {
            Audit::record(action: 'billing.webhook_rejected', resourceType: 'provider_event', resourceId: (string) $event->id, reason: 'invalid_signature');

            return $event;
        }

        if (! $event->processed && $txRef !== '') {
            $this->verifyAndActivate($txRef);
            $event->update(['processed' => true, 'processed_at' => now()]);
        }

        return $event;
    }

    /**
     * Server-side verify + atomic idempotent activation. Returns true only when
     * THIS call performed the activation.
     */
    public function verifyAndActivate(string $txRef): bool
    {
        $attempt = PaymentAttempt::acrossTenants()->where('tx_ref', $txRef)->first();

        if ($attempt === null) {
            return false;
        }

        $result = $this->gateway->verify($txRef);

        $attempt->forceFill(['verification' => $result->raw, 'verified_at' => now()])->save();

        if (! $result->isSuccess()) {
            // Pending/failed never activates a plan (BIL-04).
            $attempt->update(['status' => $result->status === 'pending' ? 'pending' : 'failed']);

            return false;
        }

        $invoice = BillingInvoice::acrossTenants()->findOrFail($attempt->billing_invoice_id);

        // Independently check amount, currency and that the ref maps to THIS invoice.
        if ($result->amountMinor !== (int) $invoice->amount_minor || $result->currency !== $invoice->currency) {
            $attempt->update(['status' => 'failed']);
            Audit::record(
                action: 'billing.payment_mismatch',
                tenantId: $invoice->tenant_id,
                resourceType: 'payment_attempt',
                resourceId: (string) $attempt->id,
                reason: 'amount_or_currency_mismatch',
                changes: [
                    'expected' => ['amount_minor' => $invoice->amount_minor, 'currency' => $invoice->currency],
                    'verified' => ['amount_minor' => $result->amountMinor, 'currency' => $result->currency],
                ],
            );

            return false;
        }

        $tenant = Tenant::findOrFail($invoice->tenant_id);

        return (bool) $this->context->withTenant($tenant, function () use ($attempt, $invoice, $tenant) {
            return DB::transaction(function () use ($attempt, $invoice, $tenant) {
                // Lock the invoice row; re-check paid under the lock (idempotency).
                $locked = BillingInvoice::query()->lockForUpdate()->find($invoice->id);

                if ($locked->isPaid()) {
                    // Already activated by a prior (duplicate) call — no second effect.
                    if ($attempt->status !== 'confirmed') {
                        $attempt->update(['status' => 'confirmed']);
                    }

                    return false;
                }

                $attempt->update(['status' => 'confirmed']);
                $locked->update(['status' => 'paid', 'paid_at' => now()]);

                if ($this->isAddonInvoice($locked)) {
                    $this->addons->activateForInvoice($tenant, $locked);
                } else {
                    $this->activateSubscription($tenant, $locked->planVersion);
                    $this->refreshEntitlementLease($tenant, $locked->planVersion);
                }
                $this->issueReceipt($tenant, $locked, $attempt);

                Audit::record(
                    action: 'billing.activated',
                    tenantId: $tenant->id,
                    resourceType: 'billing_invoice',
                    resourceId: (string) $locked->id,
                    changes: ['tx_ref' => $attempt->tx_ref, 'amount_minor' => $locked->amount_minor],
                );

                return true;
            });
        });
    }

    /**
     * Settle an invoice from an AUTHORISED manual payment (spec §25), reusing the
     * same atomic paid → activate → lease → receipt path as a verified Chapa
     * payment. Idempotent: a already-paid invoice is a no-op. Returns true only
     * when this call performed the activation.
     */
    public function settleManual(BillingInvoice $invoice, string $method, string $reference): bool
    {
        $tenant = Tenant::findOrFail($invoice->tenant_id);

        return (bool) $this->context->withTenant($tenant, function () use ($tenant, $invoice, $method, $reference) {
            return DB::transaction(function () use ($tenant, $invoice, $method, $reference) {
                $locked = BillingInvoice::query()->lockForUpdate()->find($invoice->id);

                if ($locked->isPaid()) {
                    return false;
                }

                $locked->update(['status' => 'paid', 'paid_at' => now()]);
                if ($this->isAddonInvoice($locked)) {
                    $this->addons->activateForInvoice($tenant, $locked);
                } else {
                    $this->activateSubscription($tenant, $locked->planVersion);
                    $this->refreshEntitlementLease($tenant, $locked->planVersion);
                }
                $this->issueReceipt($tenant, $locked, null, $method, $reference);

                Audit::record(
                    action: 'billing.activated',
                    tenantId: $tenant->id,
                    resourceType: 'billing_invoice',
                    resourceId: (string) $locked->id,
                    changes: ['method' => $method, 'reference' => $reference, 'amount_minor' => $locked->amount_minor],
                );

                return true;
            });
        });
    }

    /** Verify pending attempts to recover missed callbacks (BIL-06, §8.8). */
    public function reconcilePending(int $ttlMinutes = 720): int
    {
        $recovered = 0;

        PaymentAttempt::acrossTenants()
            ->where('status', 'pending')
            ->where('created_at', '>=', now()->subMinutes($ttlMinutes))
            ->orderBy('id')
            ->chunkById(100, function ($attempts) use (&$recovered) {
                foreach ($attempts as $attempt) {
                    if ($this->verifyAndActivate($attempt->tx_ref)) {
                        $recovered++;
                    }
                }
            });

        return $recovered;
    }

    /**
     * Issue the receipt for a verified payment, exactly once per invoice (spec
     * §23). The unique (tenant_id, billing_invoice_id) key makes this idempotent
     * under duplicate callbacks; runs inside the activation transaction.
     */
    private function issueReceipt(Tenant $tenant, BillingInvoice $invoice, ?PaymentAttempt $attempt = null, string $method = 'chapa', ?string $reference = null): SubscriptionReceipt
    {
        $reference = $reference ?? $attempt?->tx_ref;

        return SubscriptionReceipt::firstOrCreate(
            ['tenant_id' => $tenant->id, 'billing_invoice_id' => $invoice->id],
            [
                'payment_attempt_id' => $attempt?->id,
                'receipt_no' => 'RCPT-'.$tenant->id.'-'.now()->format('ymdHis').'-'.Str::upper(Str::random(4)),
                'amount_minor' => $invoice->amount_minor,
                'currency' => $invoice->currency,
                'method' => $method,
                'provider_reference' => $reference,
                'snapshot' => [
                    'invoice_no' => $invoice->invoice_no,
                    'reference' => $reference,
                    'amount_minor' => $invoice->amount_minor,
                    'currency' => $invoice->currency,
                    'method' => $method,
                    'paid_at' => now()->toIso8601String(),
                ],
                'issued_at' => now(),
            ],
        );
    }

    private function activateSubscription(Tenant $tenant, PlanVersion $planVersion): Subscription
    {
        $periodEnd = $this->nextPeriodEnd($planVersion->billing_period);

        $subscription = Subscription::acrossTenants()
            ->where('tenant_id', $tenant->id)
            ->latest('id')
            ->first();

        if ($subscription === null) {
            return Subscription::create([
                'plan_version_id' => $planVersion->id,
                'state' => 'active',
                'current_period_end' => $periodEnd,
            ]);
        }

        $subscription->update([
            'plan_version_id' => $planVersion->id,
            'state' => 'active',
            'current_period_end' => $periodEnd,
        ]);

        return $subscription;
    }

    private function refreshEntitlementLease(Tenant $tenant, PlanVersion $planVersion): EntitlementLease
    {
        $planVersion->loadMissing('features', 'limits.meter');

        $entitlements = [
            'features' => $planVersion->features->pluck('key')->all(),
            'limits' => $planVersion->limits->mapWithKeys(fn ($l) => [
                $l->meter->key => ['soft' => $l->soft_limit, 'hard' => $l->hard_limit],
            ])->all(),
        ];

        $payload = json_encode(['tenant_id' => $tenant->id, 'entitlements' => $entitlements]);

        return EntitlementLease::create([
            'edge_site_id' => null,
            'entitlements' => $entitlements,
            'signature' => hash_hmac('sha256', (string) $payload, (string) (config('app.key'))),
            'version' => 1,
            'issued_at' => now(),
            'expires_at' => $this->nextPeriodEnd($planVersion->billing_period),
        ]);
    }

    /** An add-on invoice activates a tenant add-on, not the subscription plan. */
    private function isAddonInvoice(BillingInvoice $invoice): bool
    {
        return ($invoice->snapshot['kind'] ?? null) === 'addon';
    }

    private function nextPeriodEnd(string $period): Carbon
    {
        $base = now();

        return match ($period) {
            'annual' => $base->copy()->addYear(),
            'quarterly' => $base->copy()->addMonths(3),
            default => $base->copy()->addMonth(),
        };
    }
}
