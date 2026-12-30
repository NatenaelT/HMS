<?php

declare(strict_types=1);

namespace App\Http\Controllers\Platform;

use App\Domain\Access\AccessManager;
use App\Domain\Access\Models\AuditEvent;
use App\Domain\Billing\Models\BillingInvoice;
use App\Domain\Billing\Models\PaymentAttempt;
use App\Domain\Commercial\Exceptions\SubscriptionAdminException;
use App\Domain\Commercial\Models\Plan;
use App\Domain\Commercial\Models\PlanVersion;
use App\Domain\Commercial\Models\Subscription;
use App\Domain\Commercial\SubscriptionAdminService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Subscription administration (brief §11, §34 Billing → Subscriptions). List and
 * manage subscriptions across tenants: upgrade/downgrade, extend grace, change
 * state, generate invoices and review history. All actions are audited.
 */
class PlatformSubscriptionController
{
    public function __construct(
        private readonly AccessManager $access,
        private readonly SubscriptionAdminService $service,
    ) {}

    public function index(Request $request): View
    {
        $this->authorizeView();

        $subs = Subscription::acrossTenants()
            ->with(['tenant', 'planVersion.plan'])
            ->when($request->filled('state'), fn ($q) => $q->where('state', $request->string('state')))
            ->get()
            ->sortBy(fn ($s) => $s->tenant?->name)
            ->values();

        return view('platform.subscriptions.index', [
            'subscriptions' => $subs,
            'states' => SubscriptionAdminService::STATES,
            'filterState' => $request->string('state')->toString(),
            'canManage' => $this->canManage(),
        ]);
    }

    public function show(int $subscription): View
    {
        $this->authorizeView();
        $sub = $this->resolve($subscription);

        $invoices = BillingInvoice::acrossTenants()->where('tenant_id', $sub->tenant_id)->latest()->get();
        $payments = PaymentAttempt::acrossTenants()->where('tenant_id', $sub->tenant_id)->latest()->get();
        $history = AuditEvent::query()
            ->where('resource_type', 'subscription')->where('resource_id', (string) $sub->id)
            ->orderByDesc('occurred_at')->limit(50)->with('actor')->get();

        return view('platform.subscriptions.show', [
            'sub' => $sub,
            'plans' => Plan::with(['versions' => fn ($q) => $q->where('state', 'published')->orderByDesc('version')])->orderBy('name')->get(),
            'invoices' => $invoices,
            'payments' => $payments,
            'history' => $history,
            'states' => SubscriptionAdminService::STATES,
            'canManage' => $this->canManage(),
        ]);
    }

    public function changePlan(Request $request, int $subscription): RedirectResponse
    {
        $this->authorizeManage();
        $sub = $this->resolve($subscription);

        $data = $request->validate([
            'plan_version_id' => ['required', 'integer', Rule::exists('plan_versions', 'id')],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $target = PlanVersion::findOrFail((int) $data['plan_version_id']);
        abort_if($target->state !== 'published', 422, 'Only a published package version can be assigned.');

        $this->service->changePlan($sub, $target, $data['reason'] ?? null);

        return back()->with('status', 'Subscription plan updated.');
    }

    public function extendGrace(Request $request, int $subscription): RedirectResponse
    {
        $this->authorizeManage();
        $sub = $this->resolve($subscription);

        $data = $request->validate([
            'days' => ['required', 'integer', 'min:1', 'max:365'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $this->service->extendGrace($sub, (int) $data['days'], $data['reason'] ?? null);

        return back()->with('status', "Grace extended by {$data['days']} days.");
    }

    public function transition(Request $request, int $subscription): RedirectResponse
    {
        $this->authorizeManage();
        $sub = $this->resolve($subscription);

        $data = $request->validate([
            'state' => ['required', Rule::in(SubscriptionAdminService::STATES)],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $this->service->transition($sub, $data['state'], $data['reason'] ?? null);
        } catch (SubscriptionAdminException $e) {
            return back()->withErrors(['state' => $e->getMessage()]);
        }

        return back()->with('status', "Subscription set to {$data['state']}.");
    }

    public function invoice(int $subscription): RedirectResponse
    {
        $this->authorizeManage();
        $sub = $this->resolve($subscription);

        $invoice = $this->service->generateInvoice($sub);

        return back()->with('status', "Open invoice {$invoice->invoice_no} generated (awaiting verified payment).");
    }

    // --- helpers -----------------------------------------------------------

    private function resolve(int $id): Subscription
    {
        return Subscription::acrossTenants()->with(['tenant', 'planVersion.plan'])->findOrFail($id);
    }

    private function authorizeView(): void
    {
        abort_unless(
            $this->canManage() || $this->access->platformAllows(Auth::user(), 'billing.view') || $this->access->platformAllows(Auth::user(), 'platform.tenants.view'),
            403,
        );
    }

    private function authorizeManage(): void
    {
        abort_unless($this->canManage(), 403);
    }

    private function canManage(): bool
    {
        return $this->access->platformAllows(Auth::user(), 'billing.manage')
            || $this->access->platformAllows(Auth::user(), 'platform.plans.manage');
    }
}
