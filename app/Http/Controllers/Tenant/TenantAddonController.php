<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Domain\Access\AccessManager;
use App\Domain\Billing\SubscriptionBilling;
use App\Domain\Commercial\AddonLifecycleService;
use App\Domain\Commercial\Exceptions\AddonException;
use App\Domain\Commercial\Models\Addon;
use App\Domain\Commercial\Models\Subscription;
use App\Domain\Commercial\Models\TenantAddon;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Tenant self-service add-on management (spec §21): browse add-ons available to
 * the current package, buy at a quantity through hosted checkout, then change
 * quantity, renew or cancel. Entitlement goes live only after the server
 * verifies payment — purchase alone grants nothing. Permission-gated (BIL).
 */
class TenantAddonController
{
    public function __construct(
        private readonly AccessManager $access,
        private readonly TenantContext $context,
        private readonly AddonLifecycleService $lifecycle,
        private readonly SubscriptionBilling $billing,
    ) {}

    public function index(): View
    {
        $tenant = $this->tenant();
        $this->authorize('billing.view');

        $subscription = Subscription::where('tenant_id', $tenant->id)->with('planVersion.plan')->first();
        $planId = $subscription?->planVersion?->plan_id;

        $available = Addon::query()
            ->where('is_active', true)
            ->with('plans:id')
            ->orderBy('sort_order')->orderBy('name')
            ->get()
            ->filter(fn (Addon $a) => $a->appliesToAllPackages()
                || ($planId !== null && $a->plans->contains('id', $planId)))
            ->values();

        $myAddons = TenantAddon::where('tenant_id', $tenant->id)
            ->with('addon')
            ->whereIn('state', ['active', 'pending_payment'])
            ->latest('id')
            ->get();

        return view('tenant.addons', [
            'subscription' => $subscription,
            'available' => $available,
            'myAddons' => $myAddons,
            'canManage' => $this->access->tenantAllows(Auth::user(), $tenant, 'billing.manage'),
        ]);
    }

    public function purchase(Request $request): RedirectResponse
    {
        $tenant = $this->tenant();
        $this->authorize('billing.manage');

        $data = $request->validate([
            'addon_id' => ['required', 'integer', 'exists:addons,id'],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:999'],
        ]);

        $addon = Addon::findOrFail((int) $data['addon_id']);

        try {
            $result = $this->lifecycle->purchase($tenant, $addon, (int) ($data['quantity'] ?? 1));
        } catch (AddonException $e) {
            return back()->withErrors(['addon_id' => $e->getMessage()]);
        }

        $attempt = $this->billing->startCheckout($result['invoice']);

        return redirect()->away($attempt->checkout_url);
    }

    public function changeQuantity(Request $request, TenantAddon $tenantAddon): RedirectResponse
    {
        $this->authorize('billing.manage');
        $data = $request->validate(['quantity' => ['required', 'integer', 'min:1', 'max:999']]);

        try {
            $this->lifecycle->changeQuantity($this->tenant(), $tenantAddon, (int) $data['quantity']);
        } catch (AddonException $e) {
            return back()->withErrors(['quantity' => $e->getMessage()]);
        }

        return back()->with('status', 'Add-on quantity updated.');
    }

    public function renew(TenantAddon $tenantAddon): RedirectResponse
    {
        $this->authorize('billing.manage');

        try {
            $this->lifecycle->renew($this->tenant(), $tenantAddon);
        } catch (AddonException $e) {
            return back()->withErrors(['renew' => $e->getMessage()]);
        }

        return back()->with('status', 'Add-on renewed.');
    }

    public function cancel(Request $request, TenantAddon $tenantAddon): RedirectResponse
    {
        $this->authorize('billing.manage');
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:255']]);

        $this->lifecycle->cancel($this->tenant(), $tenantAddon, $data['reason'] ?? null);

        return back()->with('status', 'Add-on canceled.');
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
