<?php

declare(strict_types=1);

namespace App\Domain\Commercial;

use App\Domain\Access\Audit;
use App\Domain\Billing\Models\BillingInvoice;
use App\Domain\Commercial\Exceptions\CheckoutException;
use App\Domain\Commercial\Models\CheckoutQuotation;
use App\Domain\Commercial\Models\Discount;
use App\Domain\Commercial\Models\PlanVersion;
use App\Domain\Commercial\Models\Subscription;
use App\Domain\Tenancy\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Str;

/**
 * Guided checkout backbone (spec §6, §7, §9).
 *
 * Turns a customer's SELECTIONS into (1) an immutable, server-priced quotation
 * snapshot and (2) — on demand — an open invoice whose amount is the quotation
 * total. Also starts a free trial per the package's configured trial policy. All
 * money is server-computed; the browser never supplies a price.
 */
final class CheckoutService
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly PricingCalculator $calculator,
        private readonly SubscriptionLifecycle $lifecycle,
        private readonly DiscountService $discounts,
    ) {}

    /**
     * Store a permanent quotation snapshot before any payment is initiated.
     *
     * @param  array<int, array{code: string, quantity?: int}>  $addonSelections
     */
    public function quote(Tenant $tenant, PlanVersion $version, string $cycle = 'monthly', array $addonSelections = [], ?int $createdBy = null, ?string $promoCode = null): CheckoutQuotation
    {
        $breakdown = $this->calculator->price($version, $cycle, $addonSelections);

        // Promotions apply to the package + add-ons subtotal (not the setup fee).
        $discountMinor = 0;
        $discountMeta = null;
        if ($promoCode !== null && $promoCode !== '') {
            $subtotal = $breakdown['package_amount_minor'] + $breakdown['addons_amount_minor'];
            $applied = $this->discounts->apply($promoCode, $version, $subtotal);
            $discountMinor = $applied['discount_minor'];
            $discountMeta = [
                'code' => $applied['discount']->code,
                'name' => $applied['discount']->name,
                'amount_minor' => $discountMinor,
                'requires_approval' => $applied['requires_approval'],
            ];
        }

        $total = max(0, $breakdown['total_minor'] - $discountMinor);

        return $this->context->withTenant($tenant, function () use ($tenant, $version, $cycle, $breakdown, $createdBy, $discountMinor, $discountMeta, $total) {
            $quotation = CheckoutQuotation::create([
                'plan_version_id' => $version->id,
                'reference' => 'QUO-'.$tenant->id.'-'.now()->format('ymdHis').'-'.Str::upper(Str::random(4)),
                'billing_cycle' => $cycle,
                'currency' => $breakdown['currency'],
                'package_amount_minor' => $breakdown['package_amount_minor'],
                'addons_amount_minor' => $breakdown['addons_amount_minor'],
                'setup_fee_minor' => $breakdown['setup_fee_minor'],
                'discount_minor' => $discountMinor,
                'tax_minor' => $breakdown['tax_minor'],
                'total_minor' => $total,
                'status' => CheckoutQuotation::STATUS_QUOTED,
                'created_by' => $createdBy,
                'snapshot' => [
                    'plan_id' => $version->plan_id,
                    'plan_version_id' => $version->id,
                    'version' => $version->version,
                    'billing_period' => $cycle,
                    'lines' => $breakdown['lines'],
                    'discount' => $discountMeta,
                    'captured_at' => now()->toIso8601String(),
                ],
            ]);

            Audit::record('commercial.quotation.created', $tenant->id, 'checkout_quotation', (string) $quotation->id, null, [
                'reference' => $quotation->reference,
                'total_minor' => $quotation->total_minor,
                'currency' => $quotation->currency,
            ]);

            return $quotation;
        });
    }

    /**
     * Convert a quotation into an OPEN invoice for its server-computed total.
     * Never marks anything paid — payment is verified independently (BIL).
     */
    public function convertToInvoice(CheckoutQuotation $quotation): BillingInvoice
    {
        if ($quotation->status !== CheckoutQuotation::STATUS_QUOTED) {
            throw new CheckoutException('Only an open quotation can be converted to an invoice.');
        }

        $tenant = Tenant::findOrFail($quotation->tenant_id);

        return $this->context->withTenant($tenant, function () use ($tenant, $quotation) {
            $invoice = BillingInvoice::create([
                'plan_version_id' => $quotation->plan_version_id,
                'invoice_no' => 'INV-'.$tenant->id.'-'.now()->format('ymdHis').'-'.Str::upper(Str::random(4)),
                'amount_minor' => $quotation->total_minor,   // server total, not a browser value
                'currency' => $quotation->currency,
                'status' => 'open',
                'snapshot' => array_merge($quotation->snapshot ?? [], [
                    'quotation_reference' => $quotation->reference,
                    'package_amount_minor' => $quotation->package_amount_minor,
                    'addons_amount_minor' => $quotation->addons_amount_minor,
                    'setup_fee_minor' => $quotation->setup_fee_minor,
                    'total_minor' => $quotation->total_minor,
                ]),
            ]);

            $quotation->update([
                'status' => CheckoutQuotation::STATUS_CONVERTED,
                'billing_invoice_id' => $invoice->id,
            ]);

            // Count one use of the promo code, if any was applied (spec §24).
            $code = $quotation->snapshot['discount']['code'] ?? null;
            if ($code !== null) {
                $discount = Discount::where('code', $code)->first();
                if ($discount !== null) {
                    $this->discounts->recordUse($discount);
                }
            }

            return $invoice;
        });
    }

    /**
     * Start a free trial per the package's configured policy (spec §7). Creates a
     * trial subscription (or moves a pending one to trial). No payment is taken.
     */
    public function startTrial(Tenant $tenant, PlanVersion $version): Subscription
    {
        if ((int) $version->trial_days <= 0) {
            throw new CheckoutException('This package does not offer a free trial.');
        }

        return $this->context->withTenant($tenant, function () use ($tenant, $version) {
            $existing = Subscription::where('tenant_id', $tenant->id)->latest('id')->first();
            $trialEnds = now()->addDays((int) $version->trial_days);

            if ($existing === null) {
                $subscription = Subscription::create([
                    'plan_version_id' => $version->id,
                    'state' => SubscriptionLifecycle::TRIAL,
                    'trial_ends_at' => $trialEnds,
                    'state_changed_at' => now(),
                ]);
            } else {
                $existing->update(['plan_version_id' => $version->id, 'trial_ends_at' => $trialEnds]);
                $subscription = $this->lifecycle->canTransition($existing->state, SubscriptionLifecycle::TRIAL)
                    ? $this->lifecycle->transition($existing, SubscriptionLifecycle::TRIAL, 'trial started')
                    : $existing;
            }

            Audit::record('commercial.trial.started', $tenant->id, 'subscription', (string) $subscription->id, null, [
                'plan_version_id' => $version->id,
                'trial_ends_at' => $trialEnds->toIso8601String(),
            ]);

            return $subscription;
        });
    }
}
