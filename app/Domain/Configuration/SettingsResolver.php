<?php

declare(strict_types=1);

namespace App\Domain\Configuration;

use App\Domain\Configuration\Models\SettingsVersion;
use App\Domain\Tenancy\Models\Tenant;
use App\Support\Tenancy\TenantContext;

/**
 * Reads the current published value of a typed setting for a tenant. The config
 * engine stores versioned draft/published values; backend always uses the
 * authoritative published version (ADM-06, §5). Falls back to a default.
 */
final class SettingsResolver
{
    public function __construct(private readonly TenantContext $context) {}

    public function published(Tenant $tenant, string $key, mixed $default = null): mixed
    {
        return $this->context->withTenant($tenant, function () use ($key, $default) {
            $row = SettingsVersion::query()
                ->where('key', $key)
                ->where('state', 'published')
                ->latest('version')
                ->first();

            return $row?->value['value'] ?? $default;
        });
    }
}
