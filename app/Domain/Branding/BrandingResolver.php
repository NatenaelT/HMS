<?php

declare(strict_types=1);

namespace App\Domain\Branding;

use App\Domain\Configuration\Models\SettingsVersion;
use App\Domain\Tenancy\Models\Tenant;
use App\Support\Tenancy\TenantContext;

/**
 * Resolves the effective, validated branding for a single tenant. Resolution is
 * strictly tenant-scoped — it reads only the given tenant's config-engine
 * settings and its own control-plane policy row — so one tenant's look can never
 * leak into another's (tenant isolation is the first rule, SRS §3.1).
 *
 * Precedence (highest first):
 *   1. platform override (control plane set it / locked the look)
 *   2. the tenant's published branding (config engine, versioned)
 *   3. the tenant's legacy brand JSON (just a primary colour)
 *   4. the default preset
 *
 * Whatever the source, the chosen preset is clamped to the tenant's allowed set.
 */
final class BrandingResolver
{
    public const KEY = 'branding';

    public function __construct(private readonly TenantContext $context) {}

    /** The branding shown to real visitors (published / override only). */
    public function resolve(Tenant $tenant): TenantBranding
    {
        if (($override = $tenant->brandingOverride()) !== null) {
            return $this->clamp($tenant, TenantBranding::fromArray($override, 'platform_override'));
        }

        $published = $this->publishedValue($tenant);

        if ($published !== null) {
            return $this->clamp($tenant, TenantBranding::fromArray($published, 'published'));
        }

        if (is_array($tenant->brand) && isset($tenant->brand['primary'])) {
            return $this->clamp($tenant, TenantBranding::fromArray($tenant->brand, 'legacy'));
        }

        return TenantBranding::default();
    }

    /**
     * The branding to show while previewing an unpublished draft (admin only).
     * A platform override still wins so the platform can genuinely lock a look.
     */
    public function resolveDraft(Tenant $tenant): TenantBranding
    {
        if (($override = $tenant->brandingOverride()) !== null) {
            return $this->clamp($tenant, TenantBranding::fromArray($override, 'platform_override'));
        }

        $draft = $this->draftValue($tenant);

        return $draft !== null
            ? $this->clamp($tenant, TenantBranding::fromArray($draft, 'draft'))
            : $this->resolve($tenant);
    }

    /** @return array<string,mixed>|null */
    private function publishedValue(Tenant $tenant): ?array
    {
        return $this->context->withTenant($tenant, function () {
            $row = SettingsVersion::query()
                ->where('key', self::KEY)
                ->where('state', 'published')
                ->latest('version')
                ->first();

            return is_array($row?->value) ? $row->value : null;
        });
    }

    /** @return array<string,mixed>|null */
    private function draftValue(Tenant $tenant): ?array
    {
        return $this->context->withTenant($tenant, function () {
            $row = SettingsVersion::query()
                ->where('key', self::KEY)
                ->where('state', 'draft')
                ->latest('version')
                ->first();

            return is_array($row?->value) ? $row->value : null;
        });
    }

    /**
     * Force the resolved preset into the tenant's allowed set. If a tenant picked
     * a preset the platform later disallowed, the primary/accent they explicitly
     * set are kept, but the preset label itself falls back to an allowed one.
     */
    private function clamp(Tenant $tenant, TenantBranding $branding): TenantBranding
    {
        $allowed = $tenant->allowedThemes();

        if (in_array($branding->preset, $allowed, true)) {
            return $branding;
        }

        $fallbackPreset = $allowed[0] ?? ThemePresets::DEFAULT;

        return new TenantBranding(
            preset: $fallbackPreset,
            primary: $branding->primary,
            accent: $branding->accent,
            logoUrl: $branding->logoUrl,
            font: $branding->font,
            source: $branding->source,
        );
    }
}
