<?php

declare(strict_types=1);

namespace App\Http\Controllers\Platform;

use App\Domain\Access\AccessManager;
use App\Domain\Commercial\Models\Plan;
use App\Domain\Commercial\Models\Subscription;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\TenantProvisioner;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;

/**
 * Platform (control-plane) tenant management: full CRUD plus onboarding and
 * subscription assignment. Separate boundary from tenant consoles; every action
 * is authorised against a platform permission (PLT-04, SRS §3).
 */
class PlatformTenantController
{
    public function __construct(
        private readonly AccessManager $access,
        private readonly TenantProvisioner $provisioner,
    ) {}

    public function index(): View
    {
        $this->authorize('platform.tenants.view');

        $tenants = Tenant::query()->orderBy('name')->get();

        $subscriptions = Subscription::acrossTenants()
            ->with('planVersion.plan')
            ->get()
            ->groupBy('tenant_id');

        return view('platform.tenants.index', [
            'tenants' => $tenants,
            'subscriptions' => $subscriptions,
        ]);
    }

    public function show(Tenant $tenant): View
    {
        $this->authorize('platform.tenants.view');

        $subscription = Subscription::acrossTenants()
            ->with('planVersion.plan')
            ->where('tenant_id', $tenant->id)
            ->first();

        return view('platform.tenants.show', [
            'tenant' => $tenant->loadCount(['memberships', 'properties', 'outlets']),
            'subscription' => $subscription,
            'plans' => $this->plansForSelect(),
            'owner' => $tenant->memberships()->with('user')->get()->pluck('user')->first(),
        ]);
    }

    public function create(): View
    {
        $this->authorize('platform.tenants.manage');

        return view('platform.tenants.create', [
            'plans' => $this->plansForSelect(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize('platform.tenants.manage');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'slug' => ['nullable', 'string', 'max:63', 'regex:/^[a-z0-9-]*$/'],
            'legal_name' => ['nullable', 'string', 'max:160'],
            'timezone' => ['nullable', 'string', 'max:64'],
            'currency' => ['nullable', 'string', 'size:3'],
            'default_locale' => ['nullable', 'string', 'max:5'],
            'owner_name' => ['required', 'string', 'max:120'],
            'owner_email' => ['required', 'email', 'max:160'],
            'owner_password' => ['nullable', 'string', 'min:8', 'max:72'],
            'plan_version_id' => ['nullable', 'integer', Rule::exists('plan_versions', 'id')],
        ]);

        try {
            $tenant = $this->provisioner->create($data);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['slug' => $e->getMessage()]);
        }

        return redirect()
            ->route('platform.tenants.show', $tenant)
            ->with('status', "Tenant \"{$tenant->name}\" created and onboarded.");
    }

    public function edit(Tenant $tenant): View
    {
        $this->authorize('platform.tenants.manage');

        return view('platform.tenants.edit', ['tenant' => $tenant]);
    }

    public function update(Request $request, Tenant $tenant): RedirectResponse
    {
        $this->authorize('platform.tenants.manage');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'legal_name' => ['nullable', 'string', 'max:160'],
            'timezone' => ['nullable', 'string', 'max:64'],
            'currency' => ['nullable', 'string', 'size:3'],
            'default_locale' => ['nullable', 'string', 'max:5'],
        ]);

        $this->provisioner->update($tenant, $data);

        return redirect()
            ->route('platform.tenants.show', $tenant)
            ->with('status', 'Tenant updated.');
    }

    public function suspend(Tenant $tenant): RedirectResponse
    {
        $this->authorize('platform.tenants.manage');
        $this->provisioner->suspend($tenant);

        return back()->with('status', "Tenant \"{$tenant->name}\" suspended.");
    }

    public function activate(Tenant $tenant): RedirectResponse
    {
        $this->authorize('platform.tenants.manage');
        $this->provisioner->activate($tenant);

        return back()->with('status', "Tenant \"{$tenant->name}\" activated.");
    }

    public function destroy(Tenant $tenant): RedirectResponse
    {
        $this->authorize('platform.tenants.manage');

        try {
            $this->provisioner->delete($tenant);
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['tenant' => $e->getMessage()]);
        }

        return redirect()
            ->route('platform.tenants')
            ->with('status', "Tenant \"{$tenant->name}\" deleted.");
    }

    public function assignPlan(Request $request, Tenant $tenant): RedirectResponse
    {
        $this->authorize('platform.plans.manage');

        $data = $request->validate([
            'plan_version_id' => ['required', 'integer', Rule::exists('plan_versions', 'id')],
        ]);

        $this->provisioner->assignPlan($tenant, (int) $data['plan_version_id']);

        return back()->with('status', 'Subscription updated.');
    }

    private function authorize(string $permission): void
    {
        abort_unless($this->access->platformAllows(Auth::user(), $permission), 403);
    }

    /** @return Collection<int, Plan> */
    private function plansForSelect()
    {
        return Plan::query()
            ->where('is_active', true)
            ->with(['versions' => fn ($q) => $q->orderByDesc('version')])
            ->orderBy('name')
            ->get();
    }
}
