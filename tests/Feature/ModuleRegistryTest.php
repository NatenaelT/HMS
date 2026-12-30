<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Registry\Models\ErpModule;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Central ERP Module Registry (brief §8). Verifies the 50-module catalogue, the
 * platform admin CRUD, entitlement-driven commercial availability, dependency
 * wiring, audit trail and cross-privilege protection (AT-03, AT-22).
 */
class ModuleRegistryTest extends TestCase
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

    public function test_all_fifty_modules_are_registered_across_six_categories(): void
    {
        $this->assertSame(50, ErpModule::count());
        $this->assertCount(6, ErpModule::query()->distinct()->pluck('category'));

        // Each module carries both English and Amharic names (mandatory, §8/§24).
        $this->assertSame(0, ErpModule::query()->where('name_en', '')->orWhere('name_am', '')->count());
    }

    public function test_only_implemented_entitlement_backed_modules_are_commercially_available(): void
    {
        // A roadmap module (planned, no feature flag) must never be sellable.
        $planned = ErpModule::where('code', 'revenue_management')->firstOrFail();
        $this->assertFalse($planned->isCommerciallyAvailable());

        // An implemented, feature-flagged module is sellable.
        $pms = ErpModule::where('code', 'pms')->firstOrFail();
        $this->assertTrue($pms->isCommerciallyAvailable());
    }

    public function test_platform_admin_can_view_the_registry(): void
    {
        $this->actingAs($this->admin())
            ->get($this->adminBase.'/platform/modules')
            ->assertOk()
            ->assertSee('Module registry')
            ->assertSee('Property Management System');

        // Create and edit forms render without error.
        $this->actingAs($this->admin())->get($this->adminBase.'/platform/modules/create')->assertOk();
        $pms = ErpModule::where('code', 'pms')->firstOrFail();
        $this->actingAs($this->admin())->get($this->adminBase.'/platform/modules/'.$pms->id.'/edit')->assertOk()->assertSee('Save changes');
    }

    public function test_platform_admin_can_register_a_new_module_without_touching_subscription_code(): void
    {
        $this->actingAs($this->admin())
            ->post($this->adminBase.'/platform/modules', [
                'code' => 'valet_parking',
                'category' => 'guest_experience',
                'name_en' => 'Valet Parking',
                'name_am' => 'የመኪና ማቆሚያ አገልግሎት',
                'release_status' => 'planned',
                'implementation_status' => 'not_started',
                'availability_status' => 'unavailable',
                'version' => '1.0',
                'currency' => 'ETB',
                'permissions' => 'view, create, update',
            ])
            ->assertRedirect();

        $module = ErpModule::where('code', 'valet_parking')->first();
        $this->assertNotNull($module);
        $this->assertSame(['view', 'create', 'update'], $module->permissions);
        $this->assertDatabaseHas('audit_events', [
            'action' => 'platform.module.created',
            'resource_type' => 'erp_module',
        ]);
    }

    public function test_addon_price_is_stored_as_integer_minor_units(): void
    {
        $this->actingAs($this->admin())
            ->post($this->adminBase.'/platform/modules', [
                'code' => 'premium_support',
                'category' => 'digital_admin',
                'name_en' => 'Premium Support',
                'name_am' => 'ፕሪሚየም ድጋፍ',
                'release_status' => 'production_ready',
                'implementation_status' => 'implemented',
                'availability_status' => 'available',
                'version' => '1.0',
                'currency' => 'etb',
                'addon_price' => '499.99',
            ])
            ->assertRedirect();

        $module = ErpModule::where('code', 'premium_support')->firstOrFail();
        $this->assertSame(49999, $module->addon_price_minor); // no floats stored
        $this->assertSame('ETB', $module->currency);
    }

    public function test_registering_a_module_with_an_implemented_feature_makes_it_sellable(): void
    {
        $this->actingAs($this->admin())->post($this->adminBase.'/platform/modules', [
            'code' => 'pms_plus',
            'category' => 'hotel_operations',
            'name_en' => 'PMS Plus',
            'name_am' => 'ፒኤምኤስ ፕላስ',
            'release_status' => 'production_ready',
            'implementation_status' => 'implemented',
            'availability_status' => 'available',
            'version' => '1.0',
            'currency' => 'ETB',
            'feature_key' => 'pms', // existing entitlement flag
        ])->assertRedirect();

        $this->assertTrue(ErpModule::where('code', 'pms_plus')->firstOrFail()->isCommerciallyAvailable());
    }

    public function test_module_code_must_be_unique_and_snake_case(): void
    {
        $this->actingAs($this->admin())
            ->from($this->adminBase.'/platform/modules/create')
            ->post($this->adminBase.'/platform/modules', [
                'code' => 'pms', // already exists
                'category' => 'hotel_operations',
                'name_en' => 'Dup', 'name_am' => 'ድግግሞሽ',
                'release_status' => 'planned', 'implementation_status' => 'not_started',
                'availability_status' => 'unavailable', 'version' => '1.0', 'currency' => 'ETB',
            ])
            ->assertSessionHasErrors('code');

        $this->actingAs($this->admin())
            ->from($this->adminBase.'/platform/modules/create')
            ->post($this->adminBase.'/platform/modules', [
                'code' => 'Bad Code', // not snake_case
                'category' => 'hotel_operations',
                'name_en' => 'Bad', 'name_am' => 'መጥፎ',
                'release_status' => 'planned', 'implementation_status' => 'not_started',
                'availability_status' => 'unavailable', 'version' => '1.0', 'currency' => 'ETB',
            ])
            ->assertSessionHasErrors('code');
    }

    public function test_dependencies_can_be_assigned_and_self_dependency_is_rejected(): void
    {
        $kds = ErpModule::where('code', 'kds')->firstOrFail();
        $pms = ErpModule::where('code', 'pms')->firstOrFail();

        $this->actingAs($this->admin())
            ->put($this->adminBase.'/platform/modules/'.$kds->id, [
                'code' => 'kds',
                'category' => 'restaurant_operations',
                'name_en' => 'Kitchen Display System',
                'name_am' => 'የኩሽና ማሳያ ሥርዓት',
                'release_status' => 'production_ready',
                'implementation_status' => 'implemented',
                'availability_status' => 'available',
                'version' => '1.1',
                'currency' => 'ETB',
                'feature_key' => 'kds',
                'dependencies' => [$pms->id, $kds->id], // self-dep must be dropped
            ])
            ->assertRedirect();

        $kds->refresh();
        $this->assertSame('1.1', $kds->version);
        $depIds = $kds->dependencies()->pluck('erp_modules.id')->all();
        $this->assertContains($pms->id, $depIds);
        $this->assertNotContains($kds->id, $depIds);
    }

    public function test_tenant_user_cannot_reach_the_platform_registry(): void
    {
        $this->actingAs($this->tenantOwner())
            ->get($this->adminBase.'/platform/modules')
            ->assertForbidden();

        $this->actingAs($this->tenantOwner())
            ->post($this->adminBase.'/platform/modules', [
                'code' => 'sneaky', 'category' => 'hotel_operations',
                'name_en' => 'Sneaky', 'name_am' => 'ስውር',
                'release_status' => 'planned', 'implementation_status' => 'not_started',
                'availability_status' => 'unavailable', 'version' => '1.0', 'currency' => 'ETB',
            ])
            ->assertForbidden();

        $this->assertDatabaseMissing('erp_modules', ['code' => 'sneaky']);
    }
}
