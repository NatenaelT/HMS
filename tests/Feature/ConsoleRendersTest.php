<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Smoke-render every re-skinned page through the new design-system layout to
 * catch Blade/layout regressions. Feature-gated pages may legitimately redirect
 * or 404; the contract here is simply "no 500 from the new shell".
 */
class ConsoleRendersTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_console_pages_render_without_server_error(): void
    {
        $owner = User::where('email', 'owner@addisgrand.test')->firstOrFail();
        $base = 'http://addisgrand.betanor.et';

        // Pages always available to a tenant owner (the module pages are gated
        // by subscription entitlements and covered by their own module tests).
        foreach (['/', '/front-desk', '/cms', '/branding', '/domains', '/translations'] as $path) {
            $this->actingAs($owner)->get($base.$path)->assertOk();
        }
    }

    public function test_platform_pages_render_without_server_error(): void
    {
        $admin = User::where('email', 'platform@betanor.test')->firstOrFail();
        $tenantId = Tenant::where('slug', 'addisgrand')->value('id');
        $base = 'http://hospitality-admin.betanor.et';

        foreach ([
            '/platform/tenants', '/platform/tenants/create', "/platform/tenants/{$tenantId}",
            "/platform/tenants/{$tenantId}/edit", '/platform/plans', '/platform/health',
            '/platform/domains', "/platform/tenants/{$tenantId}/branding",
        ] as $path) {
            $this->actingAs($admin)->get($base.$path)->assertOk();
        }
    }

    public function test_public_and_auth_pages_render_in_plain_layout(): void
    {
        $this->get('http://addisgrand.betanor.et/login')->assertOk();
        $this->get('http://addisgrand.betanor.et/stay')->assertOk();
    }
}
