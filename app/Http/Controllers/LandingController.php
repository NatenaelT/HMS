<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Localization\LocaleResolver;
use App\Domain\Localization\Models\UserLocalePreference;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class LandingController
{
    public function index(TenantContext $context, LocaleResolver $locales): View
    {
        $tenant = $context->tenant();

        if ($tenant !== null) {
            $locale = $locales->resolve(Auth::user(), $tenant);
            app()->setLocale($locale);
        }

        return view('landing', [
            'context' => $context,
            'tenant' => $tenant,
        ]);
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
