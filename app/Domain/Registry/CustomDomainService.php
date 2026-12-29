<?php

declare(strict_types=1);

namespace App\Domain\Registry;

use App\Domain\Access\Audit;
use App\Domain\Registry\Exceptions\DomainException;
use App\Domain\Registry\Models\Domain;
use App\Domain\Tenancy\Models\Tenant;
use Illuminate\Support\Str;

/**
 * Admin-managed custom domains (DOM-02). A tenant admin requests their own
 * domain; the platform admin walks it through the lifecycle:
 *
 *   requested -> dns_pending -> tls_pending -> active
 *                     \-> failed            \-> failed
 *   active|failed -> retired
 *
 * Hosts are stored lowercase and validated. A domain is only ever usable once
 * active (HostResolver fails closed on anything else), the tenant id it maps to
 * is stable, and the host never confers authorization. Real DNS/TLS is operated
 * out of band — this service tracks state and the operator instructions; it does
 * not change real DNS itself.
 */
final class CustomDomainService
{
    /** @var array<string, array<int, string>> legal next states */
    private const TRANSITIONS = [
        Domain::STATUS_REQUESTED => [Domain::STATUS_DNS_PENDING, Domain::STATUS_FAILED, Domain::STATUS_RETIRED],
        Domain::STATUS_DNS_PENDING => [Domain::STATUS_TLS_PENDING, Domain::STATUS_FAILED, Domain::STATUS_RETIRED],
        Domain::STATUS_TLS_PENDING => [Domain::STATUS_ACTIVE, Domain::STATUS_FAILED, Domain::STATUS_RETIRED],
        Domain::STATUS_ACTIVE => [Domain::STATUS_RETIRED, Domain::STATUS_FAILED],
        Domain::STATUS_FAILED => [Domain::STATUS_DNS_PENDING, Domain::STATUS_RETIRED],
        Domain::STATUS_RETIRED => [],
    ];

    /** Normalise a user-supplied host: lowercase, trimmed, port stripped. */
    public function normalize(string $host): string
    {
        $host = strtolower(trim($host));
        $host = preg_replace('/^https?:\/\//', '', $host) ?? $host;
        $host = explode('/', $host)[0];

        if (str_contains($host, ':')) {
            $host = explode(':', $host)[0];
        }

        return rtrim($host, '.');
    }

    /** Is this a syntactically valid public domain name? */
    public function isValidHost(string $host): bool
    {
        if ($host === '' || strlen($host) > 253 || ! str_contains($host, '.')) {
            return false;
        }

        // Each label: 1–63 chars, alnum and hyphen, not starting/ending with hyphen.
        return preg_match(
            '/^(?!-)[a-z0-9-]{1,63}(?<!-)(\.(?!-)[a-z0-9-]{1,63}(?<!-))+$/',
            $host,
        ) === 1;
    }

    /**
     * A tenant admin requests pointing their own domain at their site. The host
     * is validated, lowercased and recorded against THIS tenant only.
     */
    public function request(Tenant $tenant, string $rawHost, ?int $requestedBy = null): Domain
    {
        $host = $this->normalize($rawHost);

        if (! $this->isValidHost($host)) {
            throw new DomainException("\"{$rawHost}\" is not a valid domain name.");
        }

        $rootDomain = strtolower((string) config('betanor.root_domain'));

        if ($rootDomain !== '' && Str::endsWith($host, '.'.$rootDomain)) {
            throw new DomainException("Hosts under {$rootDomain} are platform subdomains and cannot be added as custom domains.");
        }

        if (in_array($host, $this->reservedHosts(), true)) {
            throw new DomainException('That host is reserved by the platform.');
        }

        $existing = Domain::query()->where('host', $host)->first();

        if ($existing !== null) {
            if ((int) $existing->tenant_id === (int) $tenant->id && $existing->status === Domain::STATUS_RETIRED) {
                // Re-request a previously retired domain of the same tenant.
                $existing->update([
                    'status' => Domain::STATUS_REQUESTED,
                    'is_custom' => true,
                    'verification_token' => $this->newToken(),
                    'dns_verified_at' => null,
                    'tls_issued_at' => null,
                    'activated_at' => null,
                    'last_error' => null,
                    'requested_by' => $requestedBy,
                ]);

                return $existing->refresh();
            }

            throw new DomainException('That domain is already registered.');
        }

        $domain = Domain::create([
            'tenant_id' => $tenant->id,
            'host' => $host,
            'type' => 'tenant',
            'is_custom' => true,
            'status' => Domain::STATUS_REQUESTED,
            'verification_token' => $this->newToken(),
            'requested_by' => $requestedBy,
        ]);

        Audit::record(
            action: 'domain.requested',
            tenantId: $tenant->id,
            resourceType: 'domain',
            resourceId: (string) $domain->id,
            changes: ['host' => $host],
        );

        return $domain;
    }

    /** Move a domain to the next lifecycle state, enforcing legal transitions. */
    public function transition(Domain $domain, string $to, ?string $error = null): Domain
    {
        $allowed = self::TRANSITIONS[$domain->status] ?? [];

        if (! in_array($to, $allowed, true)) {
            throw new DomainException("Cannot move a domain from {$domain->status} to {$to}.");
        }

        $attrs = ['status' => $to, 'last_checked_at' => now(), 'last_error' => null];

        match ($to) {
            Domain::STATUS_DNS_PENDING => null,
            Domain::STATUS_TLS_PENDING => $attrs['dns_verified_at'] = now(),
            Domain::STATUS_ACTIVE => [$attrs['tls_issued_at'] = now(), $attrs['activated_at'] = now()],
            Domain::STATUS_FAILED => $attrs['last_error'] = $error ?? 'Verification failed.',
            Domain::STATUS_RETIRED => null,
            default => null,
        };

        $domain->update($attrs);

        Audit::record(
            action: 'domain.transitioned',
            tenantId: $domain->tenant_id,
            resourceType: 'domain',
            resourceId: (string) $domain->id,
            changes: ['to' => $to, 'host' => $domain->host],
        );

        return $domain->refresh();
    }

    /**
     * Operator instructions for a custom domain: the DNS records to create and
     * the TLS step. Shown in the admin UI and documented; we never change real
     * DNS here.
     *
     * @return array<string, string>
     */
    public function operatorInstructions(Domain $domain): array
    {
        $root = strtolower((string) config('betanor.root_domain', 'betanor.et'));

        return [
            'verification_txt_name' => '_betanor-challenge.'.$domain->host,
            'verification_txt_value' => 'betanor-verify='.$domain->verification_token,
            'cname_target' => 'edge.'.$root,
            'note' => 'Create the TXT record to prove control, then point the host at the edge with a CNAME '
                .'(or an A record to the edge IP for an apex domain). TLS is issued automatically once DNS resolves.',
        ];
    }

    /** @return array<int, string> */
    private function reservedHosts(): array
    {
        return array_filter([
            strtolower((string) config('betanor.hosts.platform_admin')),
            strtolower((string) config('betanor.hosts.billing')),
        ]);
    }

    private function newToken(): string
    {
        return Str::lower(Str::random(40));
    }
}
