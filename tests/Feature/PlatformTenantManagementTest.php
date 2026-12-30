<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Access\Models\Role;
use App\Domain\Commercial\Models\PlanVersion;
use App\Domain\Commercial\Models\Subscription;
use App\Domain\Tenancy\Models\Membership;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\TenantProvisioner;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Control-plane tenant lifecycle: onboarding, CRUD, suspend/activate, delete
 * guard, subscription assignment and permission enforcement (PLT-01, PLT-04).
 */
class PlatformTenantManagementTest extends TestCase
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

    public function test_super_admin_can_onboard_a_tenant_end_to_end(): void
    {
        $planVersion = PlanVersion::query()->firstOrFail();

        $this->actingAs($this->admin())
            ->post($this->adminBase.'/platform/tenants', [
                'name' => 'Blue Nile Resort',
                'owner_name' => 'Mimi Alemu',
                'owner_email' => 'mimi@bluenile.test',
                'plan_version_id' => $planVersion->id,
            ])
            ->assertRedirect();

        $tenant = Tenant::where('slug', 'blue-nile-resort')->first();
        $this->assertNotNull($tenant, 'tenant row created');
        $this->assertSame('active', $tenant->status);

        // Owner user + active membership + owner role all provisioned.
        $owner = User::where('email', 'mimi@bluenile.test')->firstOrFail();
        $membership = Membership::where('user_id', $owner->id)->where('tenant_id', $tenant->id)->first();
        $this->assertNotNull($membership);
        $this->assertSame('active', $membership->status);
        $ownerRole = Role::where('tenant_id', $tenant->id)->where('key', 'tenant_owner')->firstOrFail();
        $this->assertTrue($membership->roleAssignments()->where('role_id', $ownerRole->id)->exists());

        // Subdomain registered and subscription assigned.
        $this->assertDatabaseHas('domains', ['host' => 'blue-nile-resort.betanor.et', 'tenant_id' => $tenant->id]);
        $this->assertDatabaseHas('subscriptions', ['tenant_id' => $tenant->id, 'plan_version_id' => $planVersion->id, 'state' => 'active']);
    }

    public function test_reserved_and_duplicate_slugs_are_rejected(): void
    {
        $this->actingAs($this->admin())
            ->post($this->adminBase.'/platform/tenants', [
                'name' => 'Admin', 'slug' => 'admin',
                'owner_name' => 'X', 'owner_email' => 'x@test.test',
            ])
            ->assertSessionHasErrors('slug');

        $this->actingAs($this->admin())
            ->post($this->adminBase.'/platform/tenants', [
                'name' => 'Dup', 'slug' => 'addisgrand',
                'owner_name' => 'X', 'owner_email' => 'x2@test.test',
            ])
            ->assertSessionHasErrors('slug');
    }

    public function test_suspend_then_activate_then_delete_flow(): void
    {
        $tenant = app(TenantProvisioner::class)->create([
            'name' => 'Temp Co', 'owner_email' => 'temp@test.test', 'owner_name' => 'Temp',
        ]);

        // An active tenant cannot be deleted.
        $this->actingAs($this->admin())
            ->delete($this->adminBase."/platform/tenants/{$tenant->id}")
            ->assertSessionHasErrors('tenant');
        $this->assertDatabaseHas('tenants', ['id' => $tenant->id]);

        // Suspend, then delete succeeds and the subdomain is removed.
        $this->actingAs($this->admin())->post($this->adminBase."/platform/tenants/{$tenant->id}/suspend")->assertRedirect();
        $this->assertSame('suspended', $tenant->fresh()->status);

        $this->actingAs($this->admin())->delete($this->adminBase."/platform/tenants/{$tenant->id}")->assertRedirect();
        $this->assertDatabaseMissing('tenants', ['id' => $tenant->id]);
        $this->assertDatabaseMissing('domains', ['host' => $tenant->slug.'.betanor.et']);
    }

    public function test_assign_plan_changes_the_subscription(): void
    {
        $tenant = Tenant::where('slug', 'addisgrand')->firstOrFail();
        $versions = PlanVersion::query()->get();
        $target = $versions->firstWhere(fn ($v) => $v->id !== Subscription::acrossTenants()->where('tenant_id', $tenant->id)->value('plan_version_id'))
            ?? $versions->first();

        $this->actingAs($this->admin())
            ->post($this->adminBase."/platform/tenants/{$tenant->id}/subscription", ['plan_version_id' => $target->id])
            ->assertRedirect();

        $this->assertDatabaseHas('subscriptions', ['tenant_id' => $tenant->id, 'plan_version_id' => $target->id]);
    }

    public function test_non_platform_user_cannot_manage_tenants(): void
    {
        $owner = User::where('email', 'owner@addisgrand.test')->firstOrFail();

        $this->actingAs($owner)->get($this->adminBase.'/platform/tenants/create')->assertForbidden();
        $this->actingAs($owner)->post($this->adminBase.'/platform/tenants', [
            'name' => 'Nope', 'owner_name' => 'N', 'owner_email' => 'n@test.test',
        ])->assertForbidden();

        $this->assertDatabaseMissing('tenants', ['slug' => 'nope']);
    }
}
