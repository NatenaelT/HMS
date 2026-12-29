<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Web\Models\CmsPage;
use App\Domain\Web\Services\CmsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ProvisionsTenants;
use Tests\TestCase;

/**
 * Phase 11 / WEB CMS — public content resolves only published blocks, prefers
 * the requested locale then the tenant default, and stays tenant-isolated.
 */
class CmsContentTest extends TestCase
{
    use ProvisionsTenants, RefreshDatabase;

    public function test_only_published_blocks_resolve_publicly(): void
    {
        $tenant = $this->makeTenant('cms_a', ['default_locale' => 'en', 'enabled_locales' => ['en', 'am']]);

        $this->withinTenant($tenant, function () use ($tenant) {
            $cms = app(CmsService::class);
            $cms->save('home', 'en', 'Draft hero', 'hidden');

            $this->assertNull($cms->resolvePublished($tenant, 'home', 'en'));

            $page = CmsPage::query()->where('slug', 'home')->firstOrFail();
            $cms->publish($page);

            $resolved = $cms->resolvePublished($tenant, 'home', 'en');
            $this->assertNotNull($resolved);
            $this->assertSame('Draft hero', $resolved->title);
        });
    }

    public function test_locale_falls_back_to_tenant_default(): void
    {
        $tenant = $this->makeTenant('cms_b', ['default_locale' => 'en', 'enabled_locales' => ['en', 'am']]);

        $this->withinTenant($tenant, function () use ($tenant) {
            $cms = app(CmsService::class);
            $cms->publish($cms->save('about', 'en', 'About (EN)', 'english'));

            // Requesting Amharic with no AM block falls back to the EN default.
            $resolved = $cms->resolvePublished($tenant, 'about', 'am');
            $this->assertNotNull($resolved);
            $this->assertSame('About (EN)', $resolved->title);
        });
    }

    public function test_content_is_tenant_scoped(): void
    {
        $a = $this->makeTenant('cms_scope_a', ['default_locale' => 'en']);
        $b = $this->makeTenant('cms_scope_b', ['default_locale' => 'en']);

        $this->withinTenant($a, function () {
            app(CmsService::class)->publish(app(CmsService::class)->save('home', 'en', 'A home', 'a'));
        });

        $this->withinTenant($b, function () use ($b) {
            $this->assertNull(app(CmsService::class)->resolvePublished($b, 'home', 'en'));
            $this->assertSame(0, CmsPage::query()->count());
        });
    }
}
