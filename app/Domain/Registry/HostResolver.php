<?php

declare(strict_types=1);

namespace App\Domain\Registry;

use App\Domain\Registry\Exceptions\UnknownHostException;
use App\Domain\Registry\Models\Domain;
use App\Domain\Tenancy\Models\Tenant;

/**
 * Resolves a trusted Host header to a destination, server-side (DOM-03).
 * Unknown or unverified hosts FAIL CLOSED. The host only selects a destination;
 * it is never, by itself, authorization — membership is checked separately.
 */
final class HostResolver
{
    public function resolve(string $rawHost): HostResolution
    {
        $host = $this->normalize($rawHost);

        // Configured central hosts.
        if ($host === $this->normalize((string) config('betanor.hosts.platform_admin'))) {
            return new HostResolution(HostResolution::PLATFORM_ADMIN);
        }

        if ($host === $this->normalize((string) config('betanor.hosts.billing'))) {
            return new HostResolution(HostResolution::BILLING);
        }

        // Registered host (tenant or central) in the registry.
        $domain = Domain::query()->where('host', $host)->first();

        if ($domain !== null && $domain->isActive()) {
            if ($domain->type === Domain::class || $domain->type === 'platform_admin') {
                return new HostResolution(HostResolution::PLATFORM_ADMIN);
            }

            if ($domain->type === 'billing') {
                return new HostResolution(HostResolution::BILLING);
            }

            $tenant = $domain->tenant_id ? Tenant::find($domain->tenant_id) : null;

            if ($tenant !== null && $tenant->isActive()) {
                return new HostResolution(HostResolution::TENANT, $tenant);
            }

            // Registered to a missing/suspended tenant => fail closed.
            throw new UnknownHostException("Host [{$host}] is not active.");
        }

        // Local development convenience: map a dev host to the first active
        // tenant, or to platform mode when no tenant exists yet.
        if (in_array($host, array_map([$this, 'normalize'], (array) config('betanor.local_dev_hosts', [])), true)) {
            $tenant = Tenant::where('status', 'active')->orderBy('id')->first();

            return $tenant !== null
                ? new HostResolution(HostResolution::TENANT, $tenant)
                : new HostResolution(HostResolution::PLATFORM_ADMIN);
        }

        // Unknown/unverified host: fail closed (DOM-01/03, AT-18).
        throw new UnknownHostException("Unknown host [{$host}].");
    }

    private function normalize(string $host): string
    {
        $host = strtolower(trim($host));

        // Strip any port.
        if (str_contains($host, ':')) {
            $host = explode(':', $host)[0];
        }

        return $host;
    }
}
