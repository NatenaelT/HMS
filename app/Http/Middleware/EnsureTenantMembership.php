<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Enforces that the authenticated user holds an ACTIVE membership in the
 * resolved tenant. The host selected the tenant; this is where access is
 * actually granted or denied (SRS §3.1 "host is never authorization").
 */
class EnsureTenantMembership
{
    public function __construct(private readonly TenantContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->context->hasTenant()) {
            abort(404);
        }

        $user = Auth::user();

        if ($user === null) {
            abort(401);
        }

        if ($user->membershipFor($this->context->id()) === null) {
            abort(403); // authenticated, but not a member of this tenant
        }

        return $next($request);
    }
}
