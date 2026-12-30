<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Commercial\Models\Plan;
use App\Domain\Commercial\Models\Subscription;
use App\Domain\Localization\LocaleResolver;
use App\Domain\Localization\Models\UserLocalePreference;
use App\Domain\Registry\HostResolution;
use App\Domain\Tenancy\Models\Membership;
use App\Domain\Tenancy\Models\Tenant;
use App\Http\Controllers\Commercial\CommercialController;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class LandingController
{
    public function index(Request $request, TenantContext $context, LocaleResolver $locales, CommercialController $commercial): View
    {
        $tenant = $context->tenant();

        // On the commercial host (hospitality.betanor.et), guests see the public
        // marketing site rather than the console sign-in overview (spec §3).
        $resolution = app()->bound('betanor.host_resolution') ? app('betanor.host_resolution') : null;
        if (! Auth::check() && $resolution instanceof HostResolution && $resolution->type === HostResolution::BILLING) {
            return $commercial->home($request);
        }

        if ($tenant !== null) {
            $locale = $locales->resolve(Auth::user(), $tenant);
            app()->setLocale($locale);
        }

        return view('landing', [
            'context' => $context,
            'tenant' => $tenant,
            'dashboard' => Auth::check() ? $this->dashboard($tenant) : null,
        ]);
    }

    /**
     * A small, resilient set of headline figures for the signed-in overview.
     * Everything is tenant-scoped by the active context; failures degrade to an
     * empty list rather than breaking the home page.
     *
     * @return array<string, mixed>
     */
    private function dashboard(?Tenant $tenant): array
    {
        $stats = [];

        try {
            if ($tenant !== null) {
                $subscription = Subscription::with('planVersion.plan')
                    ->where('tenant_id', $tenant->id)->first();
                $plan = $subscription?->planVersion?->plan?->name;
                $team = Membership::where('tenant_id', $tenant->id)
                    ->where('status', 'active')->count();

                $stats = [
                    ['label' => 'Plan', 'value' => $plan ?? 'No plan', 'meta' => ucfirst((string) ($subscription?->state ?? 'inactive')), 'icon' => 'billing'],
                    ['label' => 'Team members', 'value' => (string) $team, 'meta' => 'Active memberships', 'icon' => 'hr'],
                    ['label' => 'Languages', 'value' => (string) count((array) $tenant->enabled_locales), 'meta' => 'Enabled locales', 'icon' => 'translations'],
                    ['label' => 'Status', 'value' => ucfirst((string) $tenant->status), 'meta' => $tenant->currency.' · '.$tenant->timezone, 'icon' => 'shield'],
                ];
            } else {
                $tenants = Tenant::query();
                $total = (clone $tenants)->count();
                $active = (clone $tenants)->where('status', 'active')->count();
                $plans = Plan::count();

                $stats = [
                    ['label' => 'Tenants', 'value' => (string) $total, 'meta' => 'Across the platform', 'icon' => 'tenants'],
                    ['label' => 'Active', 'value' => (string) $active, 'meta' => 'Currently live', 'icon' => 'shield'],
                    ['label' => 'Plans', 'value' => (string) $plans, 'meta' => 'In the catalogue', 'icon' => 'plans'],
                ];
            }
        } catch (\Throwable) {
            $stats = [];
        }

        return ['stats' => $stats];
    }

    public function setLocale(Request $request, TenantContext $context, LocaleResolver $locales): RedirectResponse
    {
        $tenant = $context->tenant();
        $allowed = $locales->tenantLocales($tenant);

        $data = $request->validate([
            'locale' => ['required', 'string', 'in:'.implode(',', $allowed)],
        ]);

        UserLocalePreference::updateOrCreate(
            ['user_id' => Auth::id(), 'tenant_id' => $tenant->id],
            ['locale' => $data['locale']],
        );

        return back();
    }
}
