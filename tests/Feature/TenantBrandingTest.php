<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Branding\BrandingResolver;
use App\Domain\Branding\BrandingService;
use App\Domain\Branding\Exceptions\BrandingException;
use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Per-tenant theming: resolution precedence, versioned draft/publish, platform
 * policy, tenant isolation and permission-gated admin screens.
 */
class TenantBrandingTest extends TestCase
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

    public function test_published_branding_is_resolved_and_overrides_default(): void
    {
        $tenant = $this->hotel();
        app(BrandingService::class)->saveDraft($tenant, ['preset' => 'emerald', 'primary' => '#123456']);
        app(BrandingService::class)->publish($tenant);

        $branding = app(BrandingResolver::class)->resolve($tenant);

        $this->assertSame('emerald', $branding->preset);
        $this->assertSame('#123456', $branding->primary);
        $this->assertSame('published', $branding->source);
    }

    public function test_draft_is_not_visible_until_published(): void
    {
        $tenant = $this->hotel();
        app(BrandingService::class)->saveDraft($tenant, ['preset' => 'plum']);

        // Public resolve still sees the default (nothing published yet).
        $this->assertNotSame('plum', app(BrandingResolver::class)->resolve($tenant)->preset);
        // Draft resolve (admin preview) sees it.
        $this->assertSame('plum', app(BrandingResolver::class)->resolveDraft($tenant)->preset);
    }

    public function test_platform_override_wins_over_tenant_published(): void
    {
        $tenant = $this->hotel();
        app(BrandingService::class)->saveDraft($tenant, ['preset' => 'emerald']);
        app(BrandingService::class)->publish($tenant);

        app(BrandingService::class)->setPolicy($tenant, null, ['preset' => 'coral', 'primary' => '#aa0000']);

        $branding = app(BrandingResolver::class)->resolve($tenant->refresh());
        $this->assertSame('coral', $branding->preset);
        $this->assertSame('platform_override', $branding->source);
    }

    public function test_disallowed_preset_is_rejected_on_save(): void
    {
        $tenant = $this->hotel();
        app(BrandingService::class)->setPolicy($tenant, ['midnight', 'slate'], null);

        $this->expectException(BrandingException::class);
        app(BrandingService::class)->saveDraft($tenant->refresh(), ['preset' => 'coral']);
    }

    public function test_branding_is_tenant_isolated(): void
    {
        $hotel = $this->hotel();
        $cafe = $this->cafe();

        app(BrandingService::class)->saveDraft($hotel, ['preset' => 'emerald', 'primary' => '#111111']);
        app(BrandingService::class)->publish($hotel);

        // The café's branding is untouched by the hotel's.
        $cafeBranding = app(BrandingResolver::class)->resolve($cafe);
        $this->assertNotSame('#111111', $cafeBranding->primary);
        $this->assertNotSame('published', $cafeBranding->source);
    }

    public function test_owner_can_open_and_publish_branding_over_http(): void
    {
        $owner = User::where('email', 'owner@addisgrand.test')->firstOrFail();

        $this->actingAs($owner)->get('http://addisgrand.betanor.et/branding')->assertOk();

        $this->actingAs($owner)->post('http://addisgrand.betanor.et/branding', [
            'preset' => 'slate', 'primary' => '#2b3a46', 'accent' => '#2f9e9e', 'font' => 'sans',
        ])->assertRedirect();

        $this->actingAs($owner)->post('http://addisgrand.betanor.et/branding/publish')->assertRedirect();

        $this->assertSame('slate', app(BrandingResolver::class)->resolve($this->hotel())->preset);
    }

    public function test_non_member_cannot_reach_branding(): void
    {
        $outsider = User::where('email', 'owner@lalibelacafe.test')->firstOrFail();

        $this->actingAs($outsider)->get('http://addisgrand.betanor.et/branding')->assertForbidden();
    }

    public function test_platform_branding_policy_screen_requires_platform_staff(): void
    {
        $owner = User::where('email', 'owner@addisgrand.test')->firstOrFail();
        $admin = User::where('email', 'platform@betanor.test')->firstOrFail();
        $tenant = $this->hotel();

        $this->actingAs($owner)->get("http://hospitality-admin.betanor.et/platform/tenants/{$tenant->id}/branding")->assertForbidden();
        $this->actingAs($admin)->get("http://hospitality-admin.betanor.et/platform/tenants/{$tenant->id}/branding")->assertOk();
    }
}
