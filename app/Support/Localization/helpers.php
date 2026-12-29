<?php

declare(strict_types=1);

namespace App\Support\Localization;

use App\Domain\Localization\TranslationResolver;
use App\Support\Tenancy\TenantContext;

if (! function_exists('App\\Support\\Localization\\t')) {
    /**
     * Resolve a UI string for the active tenant and current app locale.
     * Falls back to the raw key when there is no active tenant (e.g. platform
     * console), so views never crash outside a tenant context.
     */
    function t(string $key, ?string $locale = null): string
    {
        /** @var TenantContext $context */
        $context = app(TenantContext::class);

        if (! $context->hasTenant()) {
            return $key;
        }

        /** @var TranslationResolver $resolver */
        $resolver = app(TranslationResolver::class);

        return $resolver->get($context->tenant(), $locale ?? app()->getLocale(), $key);
    }
}
