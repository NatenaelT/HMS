<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Commercial\Models\Plan;
use App\Domain\Platform\PlatformCmsService;
use Database\Seeders\CommercialCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Spec §3/§4 — public commercial website on the billing host. Pricing and
 * comparison are built from PUBLISHED plans only; nothing is hardcoded; draft
 * versions are never advertised; marketing pages are CMS-driven (published only).
 */
class CommercialSiteTest extends TestCase
{
    use RefreshDatabase;

    private string $host = 'http://hospitality.betanor.et';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CommercialCatalogSeeder::class);
    }

    public function test_pricing_lists_published_package_prices(): void
    {
        $this->get($this->host.'/pricing')
            ->assertOk()
            ->assertSee('Restaurant Lite')
            ->assertSee('1,500.00') // 150000 minor ETB, from data not hardcoded
            ->assertSee('Compare modules')
            ->assertSee('Restaurant POS'); // a seeded module name
    }

    public function test_pricing_never_invents_unconfigured_cycles(): void
    {
        // The seeder sets only monthly prices; no quarterly/annual are configured,
        // so those cycles must not appear (no hardcoded/invented pricing).
        $this->get($this->host.'/pricing')
            ->assertOk()
            ->assertSee('per month')
            ->assertDontSee('per year')
            ->assertDontSee('per quarter');
    }

    public function test_draft_only_package_is_not_advertised(): void
    {
        $plan = Plan::create(['key' => 'draft_only', 'name' => 'Secret Draft Plan', 'is_active' => true]);
        $plan->versions()->create([
            'version' => 1, 'state' => 'draft', 'currency' => 'ETB',
            'price_minor' => 99900, 'billing_period' => 'monthly',
        ]);

        $this->get($this->host.'/pricing')
            ->assertOk()
            ->assertDontSee('Secret Draft Plan');
    }

    public function test_industry_landing_page_renders(): void
    {
        $this->get($this->host.'/for/restaurants')
            ->assertOk()
            ->assertSee('Restaurants')
            ->assertSee('Restaurant Lite'); // fallback shows published packages
    }

    public function test_unknown_industry_and_page_are_404(): void
    {
        $this->get($this->host.'/for/space-stations')->assertNotFound();
        $this->get($this->host.'/info/not-a-page')->assertNotFound();
    }

    public function test_cms_marketing_page_serves_published_only(): void
    {
        $cms = app(PlatformCmsService::class);

        $features = $cms->save('features', 'en', ['title' => 'What you get', 'body' => '<p>Everything hospitality needs.</p>']);
        $cms->publish($features);

        // Saved but NOT published.
        $cms->save('about', 'en', ['title' => 'About Betanor', 'body' => '<p>Draft about copy.</p>']);

        $this->get($this->host.'/info/features')->assertOk()->assertSee('Everything hospitality needs.', false);
        $this->get($this->host.'/info/about')->assertNotFound();
    }

    public function test_commercial_home_renders_on_billing_host_for_guests(): void
    {
        $this->get($this->host.'/')
            ->assertOk()
            ->assertSee('See packages')
            ->assertSee('Betanor Hospitality');
    }
}
