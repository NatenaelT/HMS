<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Commercial\Exceptions\FeatureNotEntitledException;
use App\Domain\Commercial\QuotaService;
use App\Domain\FoodSafety\Models\FoodSafetyCheck;
use App\Domain\FoodSafety\Services\FoodSafetyService;
use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ProvisionsTenants;
use Tests\TestCase;

/**
 * Food Safety module (registry `food_safety`): HACCP check log, entitlement gate
 * and cross-tenant isolation.
 */
class FoodSafetyCheckTest extends TestCase
{
    use ProvisionsTenants, RefreshDatabase;

    public function test_checks_record_pass_fail_and_are_isolated(): void
    {
        $tenantA = $this->makeTenant('food_a');
        $id = null;
        $this->withinTenant($tenantA, function () use (&$id) {
            $svc = app(FoodSafetyService::class);
            $svc->logCheck(['area' => 'Walk-in fridge', 'check_type' => 'temperature', 'reading_tenths' => 41, 'passed' => true]);
            $fail = $svc->logCheck(['area' => 'Freezer', 'check_type' => 'temperature', 'reading_tenths' => -20, 'passed' => false, 'corrective_action' => 'Called engineer']);
            $id = $fail->id;

            $this->assertSame(1, FoodSafetyCheck::query()->where('passed', false)->count());
        });

        $tenantB = $this->makeTenant('food_b');
        $this->withinTenant($tenantB, function () use ($id) {
            $this->assertNull(FoodSafetyCheck::query()->find($id));
            $this->assertSame(0, FoodSafetyCheck::query()->count());
        });

        $this->assertNotNull(FoodSafetyCheck::acrossTenants()->find($id));
    }

    public function test_console_entitlement_gate(): void
    {
        $this->seed(DatabaseSeeder::class);

        $owner = User::where('email', 'owner@addisgrand.test')->firstOrFail();
        $this->actingAs($owner)->get('http://addisgrand.betanor.et/food-safety')->assertOk()->assertSee('HACCP');

        $tenant = Tenant::where('slug', 'lalibelacafe')->firstOrFail();
        // restaurant_pro gets food_safety; restaurant_lite (lalibelacafe) does not.
        $this->assertFalse(app(QuotaService::class)->isFeatureEnabled($tenant, 'food_safety'));
        $this->expectException(FeatureNotEntitledException::class);
        app(QuotaService::class)->requireFeature($tenant, 'food_safety');
    }
}
