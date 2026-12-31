<?php

use App\Domain\Commercial\Exceptions\FeatureNotEntitledException;
use App\Domain\Commercial\Exceptions\QuotaExceededException;
use App\Http\Middleware\EnsureTenantMembership;
use App\Http\Middleware\ResolveTenant;
use App\Http\Middleware\ShareBranding;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'resolve.tenant' => ResolveTenant::class,
            'tenant.member' => EnsureTenantMembership::class,
        ]);

        // Every web/api request resolves its host to a tenant/platform context.
        $middleware->appendToGroup('web', ResolveTenant::class);
        $middleware->appendToGroup('api', ResolveTenant::class);

        // Web pages are themed per tenant; share resolved branding with views.
        $middleware->appendToGroup('web', ShareBranding::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // A page whose feature isn't in the tenant's plan is an entitlement
        // state, not a server fault: render a clear "upgrade" page (403), never
        // a 500. Keeps the console functional when a plan omits a module.
        $exceptions->render(function (FeatureNotEntitledException $e, Request $request) {
            $label = Str::headline($e->featureKey);
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json(['message' => $label.' is not included in your current plan.', 'feature' => $e->featureKey], 403);
            }

            return response()->view('errors.feature', ['label' => $label], 403);
        });

        // Reaching a plan's capacity limit is likewise an expected 403, with an
        // upgrade path, rather than an unhandled error.
        $exceptions->render(function (QuotaExceededException $e, Request $request) {
            $label = Str::headline($e->meterKey);
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'message' => 'Plan limit reached for '.$label.'.',
                    'meter' => $e->meterKey, 'limit' => $e->limit,
                ], 403);
            }

            return response()->view('errors.capacity', ['label' => $label], 403);
        });
    })->create();
