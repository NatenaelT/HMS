<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Registry\CustomDomainService;
use App\Domain\Registry\Exceptions\DomainException;
use App\Domain\Registry\Exceptions\UnknownHostException;
use App\Domain\Registry\HostResolver;
use App\Domain\Registry\Models\Domain;
use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Admin-managed custom domains (DOM-02): request → DNS → TLS → active, with
 * validation, tenant isolation and fail-closed host resolution on anything
 * unverified.
 */
class CustomDomainTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function hotel(): Tenant
    {
        return Tenant::where('slug', 'addisgrand')->firstOrFail();
    }

    private function cafe(): Tenant
    {
        return Tenant::where('slug', 'lalibelacafe')->firstOrFail();
    }

    public function test_request_normalises_host_and_starts_as_requested(): void
    {
        $domain = app(CustomDomainService::class)->request($this->hotel(), 'HTTPS://WWW.AddisGrand.COM/');

        $this->assertSame('www.addisgrand.com', $domain->host);
        $this->assertSame(Domain::STATUS_REQUESTED, $domain->status);
        $this->assertTrue($domain->is_custom);
        $this->assertNotEmpty($domain->verification_token);
    }

    public function test_invalid_hosts_are_rejected(): void
    {
        $service = app(CustomDomainService::class);

        foreach (['not a host', 'nodot', '-bad.com', 'bad-.com'] as $bad) {
            try {
                $service->request($this->hotel(), $bad);
                $this->fail("Expected rejection for [{$bad}]");
            } catch (DomainException) {
                $this->assertTrue(true);
            }
        }
    }

    public function test_platform_subdomains_cannot_be_claimed_as_custom(): void
    {
        $this->expectException(DomainException::class);
        app(CustomDomainService::class)->request($this->hotel(), 'evil.betanor.et');
    }

    public function test_a_host_owned_by_another_tenant_cannot_be_requested(): void
    {
        app(CustomDomainService::class)->request($this->hotel(), 'shared.example.com');

        $this->expectException(DomainException::class);
        app(CustomDomainService::class)->request($this->cafe(), 'shared.example.com');
    }

    public function test_lifecycle_transitions_are_enforced(): void
    {
        $service = app(CustomDomainService::class);
        $domain = $service->request($this->hotel(), 'book.addisgrand.com');

        // Cannot jump straight to active.
        try {
            $service->transition($domain, Domain::STATUS_ACTIVE);
            $this->fail('Expected illegal transition to be rejected.');
        } catch (DomainException) {
            $this->assertTrue(true);
        }

        $service->transition($domain, Domain::STATUS_DNS_PENDING);
        $service->transition($domain, Domain::STATUS_TLS_PENDING);
        $domain = $service->transition($domain, Domain::STATUS_ACTIVE);

        $this->assertTrue($domain->isActive());
        $this->assertNotNull($domain->dns_verified_at);
        $this->assertNotNull($domain->tls_issued_at);
        $this->assertNotNull($domain->activated_at);
    }

    public function test_host_resolution_is_fail_closed_until_active(): void
    {
        $service = app(CustomDomainService::class);
        $domain = $service->request($this->hotel(), 'reception.addisgrand.com');

        // Not active yet → unknown host, fail closed.
        try {
            app(HostResolver::class)->resolve('reception.addisgrand.com');
            $this->fail('Expected a non-active custom host to fail closed.');
        } catch (UnknownHostException) {
            $this->assertTrue(true);
        }

        $service->transition($domain, Domain::STATUS_DNS_PENDING);
        $service->transition($domain, Domain::STATUS_TLS_PENDING);
        $service->transition($domain, Domain::STATUS_ACTIVE);

        $resolution = app(HostResolver::class)->resolve('reception.addisgrand.com');
        $this->assertTrue($resolution->isTenant());
        $this->assertSame('addisgrand', $resolution->tenant->slug);
    }

    public function test_tenant_console_only_lists_own_domains(): void
    {
        app(CustomDomainService::class)->request($this->hotel(), 'only.addisgrand.com');
        app(CustomDomainService::class)->request($this->cafe(), 'only.lalibelacafe.com');

        $owner = User::where('email', 'owner@addisgrand.test')->firstOrFail();

        $this->actingAs($owner)->get('http://addisgrand.betanor.et/domains')
            ->assertOk()
            ->assertSee('only.addisgrand.com')
            ->assertDontSee('only.lalibelacafe.com');
    }

    public function test_owner_can_request_a_domain_over_http(): void
    {
        $owner = User::where('email', 'owner@addisgrand.test')->firstOrFail();

        $this->actingAs($owner)->post('http://addisgrand.betanor.et/domains', ['host' => 'www.addisgrand.com'])
            ->assertRedirect();

        $this->assertDatabaseHas('domains', ['host' => 'www.addisgrand.com', 'tenant_id' => $this->hotel()->id, 'status' => 'requested']);
    }

    public function test_platform_can_activate_a_domain_over_http(): void
    {
        $domain = app(CustomDomainService::class)->request($this->hotel(), 'stay.addisgrand.com');
        $admin = User::where('email', 'platform@betanor.test')->firstOrFail();
        $base = 'http://hospitality-admin.betanor.et';

        foreach (['dns_pending', 'tls_pending', 'active'] as $to) {
            $this->actingAs($admin)->post("{$base}/platform/domains/{$domain->id}/transition", ['to' => $to])->assertRedirect();
        }

        $this->assertDatabaseHas('domains', ['id' => $domain->id, 'status' => 'active']);
    }

    public function test_platform_domain_console_requires_platform_staff(): void
    {
        $owner = User::where('email', 'owner@addisgrand.test')->firstOrFail();
        $admin = User::where('email', 'platform@betanor.test')->firstOrFail();

        $this->actingAs($owner)->get('http://hospitality-admin.betanor.et/platform/domains')->assertForbidden();
        $this->actingAs($admin)->get('http://hospitality-admin.betanor.et/platform/domains')->assertOk();
    }
}
