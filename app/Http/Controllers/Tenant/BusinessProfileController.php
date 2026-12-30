<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Domain\Access\AccessManager;
use App\Domain\Access\Audit;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Tenant business profile editor (brief §18): the identity and localisation of
 * the business itself — trading name, legal name, currency, timezone, default
 * language and enabled languages. Gated on tenant.settings.manage and scoped to
 * the acting tenant; the slug/subdomain is platform-managed and not editable here.
 */
class BusinessProfileController
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly AccessManager $access,
    ) {}

    public function edit(): View
    {
        $tenant = $this->authorize();

        return view('tenant.business-profile', [
            'tenant' => $tenant,
            'locales' => ['en' => 'English', 'am' => 'አማርኛ (Amharic)'],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $tenant = $this->authorize();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'legal_name' => ['nullable', 'string', 'max:200'],
            'currency' => ['required', 'string', 'size:3'],
            'timezone' => ['required', 'string', 'max:64'],
            'default_locale' => ['required', 'in:en,am'],
            'enabled_locales' => ['required', 'array', 'min:1'],
            'enabled_locales.*' => ['in:en,am'],
        ]);

        // The default language must itself be enabled.
        $enabled = array_values(array_unique($data['enabled_locales']));
        if (! in_array($data['default_locale'], $enabled, true)) {
            $enabled[] = $data['default_locale'];
        }

        $tenant->update([
            'name' => $data['name'],
            'legal_name' => $data['legal_name'] ?: null,
            'currency' => strtoupper($data['currency']),
            'timezone' => $data['timezone'],
            'default_locale' => $data['default_locale'],
            'enabled_locales' => $enabled,
        ]);

        Audit::record('tenant.profile.updated', $tenant->id, 'tenant', (string) $tenant->id, null, $data);

        return redirect()->route('business-profile.edit')->with('status', 'Business profile saved.');
    }

    private function authorize()
    {
        $tenant = $this->context->tenant();
        abort_if($tenant === null, 404);
        abort_unless($this->access->tenantAllows(Auth::user(), $tenant, 'tenant.settings.manage'), 403);

        return $tenant;
    }
}
