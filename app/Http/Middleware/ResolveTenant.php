<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Registry\Exceptions\UnknownHostException;
use App\Domain\Registry\HostResolver;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resolves the active tenant (or platform context) from the trusted Host,
 * server-side. Unknown hosts fail closed with 404 (DOM-03, AT-18). The resolved
 * tenant is a destination, not authorization — see EnsureTenantMembership.
 */
class ResolveTenant
{
    public function __construct(
        private readonly HostResolver $resolver,
        private readonly TenantContext $context,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        try {
            $resolution = $this->resolver->resolve($request->getHost());
        } catch (UnknownHostException) {
            abort(404); // fail closed
        }

        if ($resolution->isTenant()) {
            $this->context->setTenant($resolution->tenant);
        } else {
            $this->context->enterPlatformMode();
        }

        $request->attributes->set('host_resolution', $resolution);
        app()->instance('betanor.host_resolution', $resolution);

        return $next($request);
    }
}
