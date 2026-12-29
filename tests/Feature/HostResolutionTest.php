<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Registry\Exceptions\UnknownHostException;
use App\Domain\Registry\HostResolver;
use App\Domain\Tenancy\Models\Tenant;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * AT-18 / DOM-01/03 — a verified tenant host maps to its tenant; central hosts
 * map to the platform; unknown and suspended hosts fail closed.
 */
class HostResolutionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_tenant_host_resolves_to_its_tenant(): void
    {
        $resolution = app(HostResolver::class)->resolve('addisgrand.betanor.et');

        $this->assertTrue($resolution->isTenant());
        $this->assertSame('addisgrand', $resolution->tenant->slug);
    }

    public function test_requested_configuration_host_maps_to_a_tenant(): void
    {
        // hotel.betanor.et is seeded to the hotel tenant for local use.
        $resolution = app(HostResolver::class)->resolve('hotel.betanor.et');
        $this->assertTrue($resolution->isTenant());
    }

    public function test_central_host_resolves_to_platform(): void
    {
        $resolution = app(HostResolver::class)->resolve('hospitality-admin.betanor.et');
        $this->assertSame('platform_admin', $resolution->type);
    }

    public function test_unknown_host_fails_closed(): void
    {
        $this->expectException(UnknownHostException::class);
        app(HostResolver::class)->resolve('evil.example.com');
    }

    public function test_suspended_tenant_host_fails_closed(): void
    {
        Tenant::where('slug', 'addisgrand')->update(['status' => 'suspended']);

        $this->expectException(UnknownHostException::class);
        app(HostResolver::class)->resolve('addisgrand.betanor.et');
    }

    public function test_http_unknown_host_returns_404(): void
    {
        $this->get('http://evil.example.com/')->assertNotFound();
    }

    public function test_http_known_tenant_host_renders(): void
    {
        $this->get('http://addisgrand.betanor.et/')->assertOk();
    }
}
