<?php

declare(strict_types=1);

namespace App\Http\Controllers\Platform;

use App\Domain\Access\AccessManager;
use App\Domain\Branding\BrandingResolver;
use App\Domain\Branding\BrandingService;
use App\Domain\Branding\Exceptions\BrandingException;
use App\Domain\Branding\ThemePresets;
use App\Domain\Tenancy\Models\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Platform control-plane branding for a tenant: decide which preset themes the
 * tenant may use, and optionally set/lock an override look. Platform-staff only
 * (platform.tenants.manage), a separate boundary from the tenant console.
 */
class PlatformBrandingController
{
    public function __construct(
        private readonly AccessManager $access,
        private readonly BrandingService $service,
        private readonly BrandingResolver $resolver,
    ) {}

    public function edit(Tenant $tenant): View
    {
        $this->authorize();

        return view('platform.branding', [
            'tenant' => $tenant,
            'presets' => ThemePresets::all(),
            'fonts' => ThemePresets::fonts(),
            'allowed' => $tenant->allowedThemes(),
            'override' => $tenant->brandingOverride(),
            'resolved' => $this->resolver->resolve($tenant),
        ]);
    }

    public function update(Request $request, Tenant $tenant): RedirectResponse
    {
        $this->authorize();

        $data = $request->validate([
            'allowed_presets' => ['nullable', 'array'],
            'allowed_presets.*' => ['string'],
            'override_enabled' => ['nullable', 'boolean'],
            'preset' => ['nullable', 'string'],
            'primary' => ['nullable', 'string', 'max:7'],
            'accent' => ['nullable', 'string', 'max:7'],
            'font' => ['nullable', 'string'],
            'logo_url' => ['nullable', 'string', 'max:300'],
        ]);

        $override = $request->boolean('override_enabled')
            ? [
                'preset' => $data['preset'] ?? ThemePresets::DEFAULT,
                'primary' => $data['primary'] ?? null,
                'accent' => $data['accent'] ?? null,
                'font' => $data['font'] ?? null,
                'logo_url' => $data['logo_url'] ?? null,
            ]
            : null;

        try {
            $this->service->setPolicy($tenant, $data['allowed_presets'] ?? null, $override);
        } catch (BrandingException $e) {
            return back()->withErrors(['policy' => $e->getMessage()])->withInput();
        }

        return redirect()->route('platform.branding.edit', $tenant)
            ->with('status', 'Branding policy saved for '.$tenant->name.'.');
    }

    private function authorize(): void
    {
        abort_unless($this->access->platformAllows(Auth::user(), 'platform.tenants.manage'), 403);
    }
}
