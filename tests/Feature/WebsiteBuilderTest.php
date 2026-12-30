<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Web\Models\TenantWebsitePage;
use App\Domain\Web\Services\WebsiteBuilderService;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ProvisionsTenants;
use Tests\TestCase;

/**
 * Tenant website builder (brief §23): section-based pages with draft/publish/
 * rollback. Booking/ordering/delivery sections only go live when the tenant is
 * entitled to the backing module. New tenant-owned table is cross-tenant safe.
 */
class WebsiteBuilderTest extends TestCase
{
    use ProvisionsTenants, RefreshDatabase;

    private WebsiteBuilderService $builder;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->builder = app(WebsiteBuilderService::class);
    }

    private function cafe(): Tenant
    {
        return Tenant::where('slug', 'lalibelacafe')->firstOrFail(); // restaurant_lite => pos, no pms
    }

    public function test_create_add_reorder_and_publish_a_page(): void
    {
        $tenant = $this->cafe();
        $page = $this->builder->create($tenant, 'home', 'Welcome');

        $this->builder->addSection($tenant, $page, 'banner', ['heading' => 'Taste Lalibela']);
        $this->builder->addSection($tenant, $page, 'text', ['heading' => 'Our story', 'body' => 'Since 2010.']);
        $page->refresh();
        $this->assertCount(2, $page->sections);

        $this->builder->moveSection($tenant, $page, 1, 'up');
        $this->assertSame('text', $page->fresh()->sections[0]['type']);

        $this->builder->publish($tenant, $page);
        $this->assertTrue($page->fresh()->isPublished());
        $this->assertCount(2, $page->fresh()->published_sections);
    }

    public function test_rollback_restores_the_published_sections(): void
    {
        $tenant = $this->cafe();
        $page = $this->builder->create($tenant, 'about', 'About');
        $this->builder->addSection($tenant, $page, 'text', ['heading' => 'Original']);
        $this->builder->publish($tenant, $page);

        $this->builder->addSection($tenant, $page, 'text', ['heading' => 'Draft only']);
        $this->assertCount(2, $page->fresh()->sections);

        $this->builder->rollback($tenant, $page);
        $this->assertCount(1, $page->fresh()->sections); // back to the single published section
    }

    public function test_gated_section_is_unavailable_without_entitlement(): void
    {
        $tenant = $this->cafe(); // restaurant_lite has pos but NOT pms
        $page = $this->builder->create($tenant, 'booking', 'Book a table');
        $this->builder->addSection($tenant, $page, 'food_order', ['heading' => 'Order online']); // pos -> available
        $this->builder->addSection($tenant, $page, 'booking', ['heading' => 'Book a room']);      // pms -> unavailable

        $rows = $this->builder->sectionsWithAvailability($tenant, $page->fresh()->sections);
        $this->assertTrue($rows[0]['available']);   // food_order (pos entitled)
        $this->assertFalse($rows[1]['available']);  // booking (pms not entitled)
    }

    public function test_pages_are_isolated_across_tenants(): void
    {
        $cafe = $this->cafe();
        $page = $this->builder->create($cafe, 'home', 'Cafe home');

        $rival = $this->makeTenant('rivalweb');
        $this->withinTenant($rival, function () use ($page) {
            $this->assertNull(TenantWebsitePage::query()->find($page->id));
        });
        $this->assertNotNull(TenantWebsitePage::acrossTenants()->find($page->id));
    }

    public function test_builder_screen_renders_and_gates_non_managers(): void
    {
        $owner = User::where('email', 'owner@lalibelacafe.test')->firstOrFail();
        $this->actingAs($owner)->get('http://lalibelacafe.betanor.et/website')->assertOk()->assertSee('Website builder');

        $waiter = $this->makeMember($this->cafe(), 'waiter', 'waiter@lalibelacafe.test');
        $this->actingAs($waiter)->get('http://lalibelacafe.betanor.et/website')->assertForbidden();
    }
}
