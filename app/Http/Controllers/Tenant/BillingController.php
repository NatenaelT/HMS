<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Domain\Access\AccessManager;
use App\Domain\Billing\Models\BillingInvoice;
use App\Domain\Billing\Models\PaymentAttempt;
use App\Domain\Billing\SubscriptionBilling;
use App\Domain\Commercial\CheckoutService;
use App\Domain\Commercial\Exceptions\CheckoutException;
use App\Domain\Commercial\Models\Plan;
use App\Domain\Commercial\Models\PlanVersion;
use App\Domain\Commercial\Models\Subscription;
use App\Domain\Commercial\PricingCalculator;
use App\Domain\Commercial\SubscriptionPortalService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Tenant self-service subscription & billing. The owner views the current plan,
 * picks a plan and completes hosted checkout. The browser return is NEVER proof
 * of payment — activation only happens via server-side verification (BIL), so
 * the return screen reports the verified state rather than trusting the redirect.
 */
class BillingController
{
    public function __construct(
        private readonly AccessManager $access,
        private readonly SubscriptionBilling $billing,
        private readonly TenantContext $context,
        private readonly SubscriptionPortalService $portal,
        private readonly CheckoutService $checkout,
    ) {}

    public function index(): View
    {
        $tenant = $this->tenant();
        $this->authorize('billing.view');

        $subscription = Subscription::where('tenant_id', $tenant->id)->with('planVersion.plan')->first();

        $plans = Plan::query()
            ->where('is_active', true)
            ->with(['versions' => fn ($q) => $q->where('state', 'published')->orderBy('version')])
            ->orderBy('name')
            ->get()
            ->filter(fn ($p) => $p->versions->isNotEmpty())
            ->values();

        $recentInvoices = BillingInvoice::where('tenant_id', $tenant->id)->latest()->limit(5)->get();

        return view('tenant.billing', [
            'subscription' => $subscription,
            'plans' => $plans,
            'recentInvoices' => $recentInvoices,
            'portal' => $this->portal->forTenant($tenant),
            'canManage' => $this->access->tenantAllows(Auth::user(), $tenant, 'billing.manage'),
        ]);
    }

    /** Create an invoice for the chosen plan and open hosted checkout. */
    public function checkout(Request $request): RedirectResponse
    {
        $tenant = $this->tenant();
        $this->authorize('billing.manage');

        $data = $request->validate([
            'plan_version_id' => [
                'required', 'integer',
                Rule::exists('plan_versions', 'id')->where('state', 'published'),
            ],
            'billing_cycle' => ['nullable', 'string', Rule::in(PricingCalculator::CYCLES)],
            'addons' => ['nullable', 'array'],
            'addons.*.code' => ['required_with:addons', 'string'],
            'addons.*.quantity' => ['nullable', 'integer', 'min:1', 'max:999'],
            'promo_code' => ['nullable', 'string', 'max:64'],
        ]);

        $planVersion = PlanVersion::findOrFail((int) $data['plan_version_id']);
        $cycle = $data['billing_cycle'] ?? 'monthly';
        $addons = array_values($data['addons'] ?? []);

        try {
            // Store a permanent, server-priced quotation snapshot before payment
            // (spec §6/§9), then invoice its total. The browser never sets a price.
            $quotation = $this->checkout->quote($tenant, $planVersion, $cycle, $addons, Auth::id(), $data['promo_code'] ?? null);
            $invoice = $this->checkout->convertToInvoice($quotation);
        } catch (CheckoutException $e) {
            return back()->withErrors(['plan_version_id' => $e->getMessage()]);
        }

        $attempt = $this->billing->startCheckout($invoice);

        // Redirect to the hosted checkout (the labelled simulator in non-prod).
        return redirect()->away($attempt->checkout_url);
    }

    /** Return target after checkout: show the server-verified result only. */
    public function return(Request $request, string $txRef): View
    {
        $tenant = $this->tenant();
        $this->authorize('billing.view');

        $attempt = PaymentAttempt::where('tenant_id', $tenant->id)->where('tx_ref', $txRef)->first();

        // Best-effort recovery: if the webhook has not arrived yet, verify now.
        if ($attempt && in_array($attempt->status, ['pending', 'initiated'], true)) {
            $this->billing->verifyAndActivate($txRef);
            $attempt->refresh();
        }

        $invoice = $attempt
            ? BillingInvoice::where('tenant_id', $tenant->id)->find($attempt->billing_invoice_id)
            : null;

        return view('tenant.billing-return', [
            'attempt' => $attempt,
            'invoice' => $invoice,
            'paid' => $invoice?->status === 'paid',
        ]);
    }

    private function tenant()
    {
        return $this->context->tenant();
    }

    private function authorize(string $permission): void
    {
        abort_unless(
            $this->access->tenantAllows(Auth::user(), $this->tenant(), $permission),
            403
        );
    }
}
