<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Commercial\Models\Feature;
use App\Domain\Commercial\Models\Subscription;
use App\Domain\Commercial\SubscriptionPortalService;
use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ProvisionsTenants;
use Tests\TestCase;

/**
 * Tenant subscription portal (brief §25): a read-only view of what the plan
 * includes (modules, optional add-ons), capacity usage and payment history.
 * Entitlements come from the active subscription; the portal never changes them.
 */
class SubscriptionPortalTest extends TestCase
{
    use ProvisionsTenants, RefreshDatabase;

    private SubscriptionPortalService $portal;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->portal = app(SubscriptionPortalService::class);
    }

    private function cafe(): Tenant
    {
        return Tenant::where('slug', 'lalibelacafe')->firstOrFail(); // restaurant_lite => [pos]
    }

    public function test_portal_lists_included_modules_from_the_plan(): void
    {
        $data = $this->portal->forTenant($this->cafe());

        // Restaurant Lite includes the POS feature -> the Restaurant POS module shows.
        $this->assertContains('Restaurant POS', $data['modules']['included']);
        $this->assertIsArray($data['modules']['optional']);
    }

    public function test_optional_plan_feature_appears_as_optional_module(): void
    {
        $cafe = $this->cafe();
        $version = $this->withinTenant($cafe, fn () => Subscription::query()
            ->whereIn('state', Subscription::ACTIVE_STATES)->latest('id')->first()->planVersion);
        $version->features()->attach(Feature::where('key', 'inventory')->firstOrFail()->id, ['is_optional' => true]);

        $data = $this->portal->forTenant($cafe);
        $this->assertNotEmpty($data['modules']['optional']); // inventory-backed modules surface as optional
    }

    public function test_capacity_lists_constrained_meters(): void
    {
        $data = $this->portal->forTenant($this->cafe());

        $this->assertNotEmpty($data['capacity']);
        $labels = collect($data['capacity'])->pluck('label');
        $this->assertTrue($labels->contains('Active staff'));
    }

    public function test_tenant_without_subscription_is_empty_but_safe(): void
    {
        $data = $this->portal->forTenant($this->makeTenant('nosubco'));

        $this->assertSame([], $data['modules']['included']);
        $this->assertTrue($data['addons']->isEmpty());
    }

    public function test_portal_screen_renders_with_entitlements(): void
    {
        $owner = User::where('email', 'owner@lalibelacafe.test')->firstOrFail();

        $this->actingAs($owner)
            ->get('http://lalibelacafe.betanor.et/billing')
            ->assertOk()
            ->assertSee('Included in your plan')
            ->assertSee('Capacity usage');
    }
}
