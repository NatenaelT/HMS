<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Commercial\Models\Addon;
use App\Domain\Commercial\Models\Plan;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Add-on catalogue (brief §10). Covers creation with package scoping and
 * meter/feature linkage, minor-unit pricing, activate/deactivate, audit trail
 * and cross-privilege protection (AT-06, AT-22).
 */
class AddonCatalogTest extends TestCase
{
    use RefreshDatabase;

    private string $adminBase = 'http://hospitality-admin.betanor.et';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function admin(): User
    {
        return User::where('email', 'platform@betanor.test')->firstOrFail();
    }

    private function tenantOwner(): User
    {
        return User::where('email', 'owner@addisgrand.test')->firstOrFail();
    }

    public function test_starter_catalogue_is_seeded(): void
    {
        $this->assertGreaterThanOrEqual(10, Addon::count());
        $this->assertTrue(Addon::where('code', 'premium_support')->exists());
    }

    public function test_admin_creates_an_addon_scoped_to_a_package(): void
    {
        $plan = Plan::firstOrFail();

        $this->actingAs($this->admin())
            ->post($this->adminBase.'/platform/addons', [
                'code' => 'vip_concierge',
                'name' => 'VIP Concierge',
                'category' => 'support',
                'price' => '750.50',
                'currency' => 'etb',
                'billing_frequency' => 'monthly',
                'default_quantity' => 1,
                'plan_ids' => [$plan->id],
            ])
            ->assertRedirect();

        $addon = Addon::where('code', 'vip_concierge')->firstOrFail();
        $this->assertSame(75050, $addon->price_minor); // minor units, no float
        $this->assertSame('ETB', $addon->currency);
        $this->assertFalse($addon->appliesToAllPackages());
        $this->assertTrue($addon->plans->contains($plan));
        $this->assertDatabaseHas('audit_events', ['action' => 'platform.addon.created']);
    }

    public function test_capacity_and_feature_linkage_must_reference_real_keys(): void
    {
        $this->actingAs($this->admin())
            ->from($this->adminBase.'/platform/addons/create')
            ->post($this->adminBase.'/platform/addons', [
                'code' => 'bad_link', 'name' => 'Bad', 'category' => 'storage',
                'price' => '10', 'currency' => 'ETB', 'billing_frequency' => 'monthly',
                'capacity_meter_key' => 'not_a_meter',
            ])
            ->assertSessionHasErrors('capacity_meter_key');
    }

    public function test_addon_can_be_deactivated_and_reactivated(): void
    {
        $addon = Addon::where('code', 'training')->firstOrFail();

        $this->actingAs($this->admin())->post($this->adminBase.'/platform/addons/'.$addon->id.'/deactivate')->assertRedirect();
        $this->assertFalse($addon->fresh()->is_active);

        $this->actingAs($this->admin())->post($this->adminBase.'/platform/addons/'.$addon->id.'/activate')->assertRedirect();
        $this->assertTrue($addon->fresh()->is_active);
    }

    public function test_catalogue_pages_render(): void
    {
        $this->actingAs($this->admin())->get($this->adminBase.'/platform/addons')->assertOk()->assertSee('Add-ons');
        $this->actingAs($this->admin())->get($this->adminBase.'/platform/addons/create')->assertOk()->assertSee('New add-on');
        $addon = Addon::firstOrFail();
        $this->actingAs($this->admin())->get($this->adminBase.'/platform/addons/'.$addon->id.'/edit')->assertOk();
    }

    public function test_tenant_user_cannot_manage_addons(): void
    {
        $this->actingAs($this->tenantOwner())->get($this->adminBase.'/platform/addons/create')->assertForbidden();
        $this->actingAs($this->tenantOwner())
            ->post($this->adminBase.'/platform/addons', [
                'code' => 'sneaky_addon', 'name' => 'X', 'category' => 'other',
                'price' => '1', 'currency' => 'ETB', 'billing_frequency' => 'monthly',
            ])
            ->assertForbidden();
        $this->assertDatabaseMissing('addons', ['code' => 'sneaky_addon']);
    }
}
