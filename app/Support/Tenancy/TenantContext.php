<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use App\Domain\Tenancy\Models\Tenant;
use RuntimeException;

/**
 * Request-scoped holder of the verified active tenant.
 *
 * The active tenant is resolved from a verified membership (see ResolveTenant
 * middleware), NEVER from a tenant id supplied by the browser (SRS §3.1).
 *
 * Two explicit modes exist besides "a tenant is active":
 *  - platform mode: control-plane code that legitimately spans tenants.
 *  - neither: queries on tenant-owned models fail closed.
 */
final class TenantContext
{
    private ?Tenant $tenant = null;

    private bool $platformMode = false;

    public function setTenant(Tenant $tenant): void
    {
        $this->tenant = $tenant;
        $this->platformMode = false;
    }

    public function enterPlatformMode(): void
    {
        $this->tenant = null;
        $this->platformMode = true;
    }

    public function clear(): void
    {
        $this->tenant = null;
        $this->platformMode = false;
    }

    public function hasTenant(): bool
    {
        return $this->tenant !== null;
    }

    public function isPlatformMode(): bool
    {
        return $this->platformMode;
    }

    public function tenant(): ?Tenant
    {
        return $this->tenant;
    }

    public function id(): int
    {
        if ($this->tenant === null) {
            throw new RuntimeException('No active tenant in context.');
        }

        return (int) $this->tenant->id;
    }

    /**
     * Run a callback with a specific tenant active, restoring prior state after.
     * Used by jobs/outbox consumers which must set explicit context (SRS §3).
     */
    public function withTenant(Tenant $tenant, callable $callback): mixed
    {
        $priorTenant = $this->tenant;
        $priorPlatform = $this->platformMode;

        $this->setTenant($tenant);

        try {
            return $callback();
        } finally {
            $this->tenant = $priorTenant;
            $this->platformMode = $priorPlatform;
        }
    }

    /** Run a callback in platform (cross-tenant) mode, restoring prior state. */
    public function withPlatform(callable $callback): mixed
    {
        $priorTenant = $this->tenant;
        $priorPlatform = $this->platformMode;

        $this->enterPlatformMode();

        try {
            return $callback();
        } finally {
            $this->tenant = $priorTenant;
            $this->platformMode = $priorPlatform;
        }
    }
}
