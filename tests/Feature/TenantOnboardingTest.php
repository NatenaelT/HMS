<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Tenancy\Models\Property;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\OnboardingService;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ProvisionsTenants;
use Tests\TestCase;

/**
 * Tenant onboarding wizard (brief §16): a guided, resumable first-run checklist.
 * Steps are detected from real data where possible and otherwise acknowledged
 * manually; progress persists and completion is stamped automatically.
 */
class TenantOnboardingTest extends TestCase
{
    use ProvisionsTenants, RefreshDatabase;

    private OnboardingService $onboarding;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->onboarding = app(OnboardingService::class);
    }

    private function stepState(Tenant $tenant, string $key): array
    {
        foreach ($this->onboarding->progress($tenant)['steps'] as $step) {
            if ($step['key'] === $key) {
                return $step;
            }
        }

        return [];
    }

    public function test_fresh_tenant_starts_mostly_incomplete(): void
    {
        $tenant = $this->makeTenant('freshco'); // no legal name, brand, properties, staff

        $progress = $this->onboarding->progress($tenant);

        $this->assertFalse($progress['complete']);
        $this->assertFalse($this->stepState($tenant, 'profile')['done']); // no legal name yet
        $this->assertTrue($this->stepState($tenant, 'language')['done']);  // locales seeded at creation
    }

    public function test_steps_auto_complete_from_real_data(): void
    {
        $tenant = $this->makeTenant('freshco');

        $tenant->update(['legal_name' => 'Fresh Co PLC']);
        $this->assertTrue($this->stepState($tenant, 'profile')['done']);

        $this->withinTenant($tenant, fn () => Property::create(['name' => 'HQ', 'status' => 'active']));
        $this->assertTrue($this->stepState($tenant, 'properties')['done']);
    }

    public function test_manual_step_can_be_marked_and_reset(): void
    {
        $tenant = $this->makeTenant('freshco');

        $this->assertFalse($this->stepState($tenant, 'modules')['done']);
        $this->onboarding->markStep($tenant, 'modules', 'done');
        $this->assertTrue($this->stepState($tenant, 'modules')['done']);

        $this->onboarding->markStep($tenant, 'modules', 'reset');
        $this->assertFalse($this->stepState($tenant, 'modules')['done']);
    }

    public function test_completion_is_stamped_when_every_step_is_done(): void
    {
        $tenant = $this->makeTenant('freshco');

        foreach (OnboardingService::STEPS as $def) {
            $this->onboarding->markStep($tenant, $def['key'], 'done');
        }

        $progress = $this->onboarding->progress($tenant);
        $this->assertTrue($progress['complete']);
        $this->assertDatabaseHas('tenant_onboardings', ['tenant_id' => $tenant->id]);
        $this->assertNotNull($this->onboarding->record($tenant)->completed_at);
    }

    public function test_wizard_and_profile_screens_render_for_owner(): void
    {
        $owner = User::where('email', 'owner@addisgrand.test')->firstOrFail();

        $this->actingAs($owner)->get('http://addisgrand.betanor.et/onboarding')->assertOk()->assertSee('Getting started');
        $this->actingAs($owner)->get('http://addisgrand.betanor.et/business-profile')->assertOk()->assertSee('Business profile');
    }

    public function test_owner_can_update_business_profile(): void
    {
        $owner = User::where('email', 'owner@addisgrand.test')->firstOrFail();

        $this->actingAs($owner)->put('http://addisgrand.betanor.et/business-profile', [
            'name' => 'Addis Grand Hotel', 'legal_name' => 'Addis Grand Hospitality PLC',
            'currency' => 'etb', 'timezone' => 'Africa/Addis_Ababa',
            'default_locale' => 'en', 'enabled_locales' => ['en', 'am'],
        ])->assertRedirect();

        $this->assertDatabaseHas('tenants', ['slug' => 'addisgrand', 'legal_name' => 'Addis Grand Hospitality PLC', 'currency' => 'ETB']);
    }

    public function test_member_without_permission_is_forbidden(): void
    {
        $waiter = $this->makeMember(Tenant::where('slug', 'addisgrand')->firstOrFail(), 'waiter', 'waiter@addisgrand.test');

        $this->actingAs($waiter)->get('http://addisgrand.betanor.et/onboarding')->assertForbidden();
    }
}
