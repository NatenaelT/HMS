<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Access\AccessManager;
use App\Domain\Branding\BrandingResolver;
use App\Domain\Branding\TenantBranding;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Shares the active tenant's resolved branding with every view, so the layout
 * can theme itself from two safe brand colours. Runs after ResolveTenant, so the
 * tenant is already fixed from the trusted host — branding is only ever read for
 * the tenant bound to this request (no cross-tenant leakage).
 *
 * A tenant admin with branding.manage may append ?brand_preview=1 to preview
 * their unpublished draft; everyone else always sees the published branding.
 */
class ShareBranding
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly BrandingResolver $resolver,
        private readonly AccessManager $access,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $tenant = $this->context->tenant();

        if ($tenant === null) {
            View::share('branding', TenantBranding::default());

            return $next($request);
        }

        $preview = $request->boolean('brand_preview')
            && ($user = Auth::user()) !== null
            && $this->access->tenantAllows($user, $tenant, 'branding.manage');

        $branding = $preview
            ? $this->resolver->resolveDraft($tenant)
            : $this->resolver->resolve($tenant);

        View::share('branding', $branding);
        View::share('brandPreview', $preview);

        return $next($request);
    }
}
