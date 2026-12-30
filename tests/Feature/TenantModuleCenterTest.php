<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Commercial\Models\Feature;
use App\Domain\Commercial\Models\Subscription;
use App\Domain\Registry\TenantModuleCenter;
use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ProvisionsTenants;
use Tests\TestCase;

/**
 * Tenant Module Control Center (brief §21): the tenant sees which registry
 * modules are active on its plan, included-but-pending, available as add-ons,
 * locked behind an upgrade, or still on the roadmap. Entitlements come from the
 * active subscription only — never from the host or the browser.
 */
class TenantModuleCenterTest extends TestCase
{
    use ProvisionsTenants, RefreshDatabase;

    private TenantModuleCenter $center;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->center = app(TenantModuleCenter::class);
    }

    /** @return array<string,string> code => status, flattened across categories */
    private function statusByCode(Tenant $tenant): array
    {
        $out = [];
        foreach ($this->center->forTenant($tenant)['groups'] as $rows) {
            foreach ($rows as $row) {
                $out[$row['module']->code] = $row['status'];
            }
        }

        return $out;
    }

    private function cafe(): Tenant
    {
        return Tenant::where('slug', 'lalibelacafe')->firstOrFail(); // restaurant_lite => features: [pos]
    }

    public function test_entitled_implemented_module_is_active(): void
    {
        $this->assertSame('active', $this->statusByCode($this->cafe())['pos']);
    }

    public function test_implemented_module_outside_plan_requires_upgrade(): void
    {
        $status = $this->statusByCode($this->cafe());

        // kds is implemented but not in Restaurant Lite -> locked behind an upgrade.
        $this->assertSame('upgrade_required', $status['kds']);
    }

    public function test_module_without_a_feature_is_roadmap(): void
    {
        // crs (Central Reservation System) links to no feature flag yet.
        $this->assertSame('roadmap', $this->statusByCode($this->cafe())['crs']);
    }

    public function test_optional_plan_feature_is_offered_as_an_addon(): void
    {
        $cafe = $this->cafe();
        $version = $this->withinTenant($cafe, fn () => Subscription::query()
            ->whereIn('state', Subscription::ACTIVE_STATES)->latest('id')->first()->planVersion);

        // Attach "inventory" to the plan as an optional feature (add-on).
        $version->features()->attach(Feature::where('key', 'inventory')->firstOrFail()->id, ['is_optional' => true]);

        // recipe_costing maps to the inventory feature and is implemented.
        $this->assertSame('optional', $this->statusByCode($cafe)['recipe_costing']);
    }

    public function test_tenant_with_no_subscription_sees_no_active_modules(): void
    {
        $tenant = $this->makeTenant('nosub');
        $result = $this->center->forTenant($tenant);

        $this->assertFalse($result['has_subscription']);
        $this->assertSame(0, $result['counts']['active']);
    }

    public function test_control_center_screen_renders_for_an_authorised_owner(): void
    {
        $owner = User::where('email', 'owner@lalibelacafe.test')->firstOrFail();

        $this->actingAs($owner)
            ->get('http://lalibelacafe.betanor.et/modules')
            ->assertOk()
            ->assertSee('My modules')
            ->assertSee('Restaurant POS');
    }

    public function test_member_without_permission_is_forbidden(): void
    {
        $cafe = $this->cafe();
        $waiter = $this->makeMember($cafe, 'waiter', 'waiter@lalibelacafe.test');

        $this->actingAs($waiter)
            ->get('http://lalibelacafe.betanor.et/modules')
            ->assertForbidden();
    }
}
