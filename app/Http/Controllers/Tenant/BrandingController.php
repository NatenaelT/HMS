<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Domain\Access\AccessManager;
use App\Domain\Branding\BrandingResolver;
use App\Domain\Branding\BrandingService;
use App\Domain\Branding\Exceptions\BrandingException;
use App\Domain\Branding\ThemePresets;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Tenant-admin branding console: choose a preset, set brand colours, logo and
 * font, preview the draft, then publish. Permission-gated on branding.manage and
 * scoped to the acting tenant only.
 */
class BrandingController
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly AccessManager $access,
        private readonly BrandingService $service,
        private readonly BrandingResolver $resolver,
    ) {}

    public function index(): View
    {
        $tenant = $this->authorize();

        $allowed = $tenant->allowedThemes();
        $presets = array_intersect_key(ThemePresets::all(), array_flip($allowed));

        return view('tenant.branding', [
            'tenant' => $tenant,
            'presets' => $presets,
            'fonts' => ThemePresets::fonts(),
            'published' => $this->resolver->resolve($tenant),
            'draft' => $this->service->draft($tenant),
            'locked' => $tenant->brandingOverride() !== null,
        ]);
    }

    public function save(Request $request): RedirectResponse
    {
        $tenant = $this->authorize();

        $data = $request->validate([
            'preset' => ['required', 'string'],
            'primary' => ['nullable', 'string', 'max:7'],
            'accent' => ['nullable', 'string', 'max:7'],
            'font' => ['nullable', 'string'],
            'logo_url' => ['nullable', 'string', 'max:300'],
        ]);

        try {
            $this->service->saveDraft($tenant, $data);
        } catch (BrandingException $e) {
            return back()->withErrors(['branding' => $e->getMessage()])->withInput();
        }

        return redirect()->route('branding.index', ['brand_preview' => 1])
            ->with('status', 'Draft saved. This is a live preview — publish to make it visible to everyone.');
    }

    public function publish(): RedirectResponse
    {
        $tenant = $this->authorize();

        try {
            $this->service->publish($tenant);
        } catch (BrandingException $e) {
            return back()->withErrors(['branding' => $e->getMessage()]);
        }

        return redirect()->route('branding.index')->with('status', 'Branding published. Your new look is now live.');
    }

    private function authorize()
    {
        $tenant = $this->context->tenant();
        abort_if($tenant === null, 404);
        abort_unless($this->access->tenantAllows(Auth::user(), $tenant, 'branding.manage'), 403);

        return $tenant;
    }
}
