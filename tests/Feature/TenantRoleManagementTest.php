<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Access\Models\Role;
use App\Domain\Access\TenantRoleService;
use App\Domain\Tenancy\Models\Membership;
use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\Concerns\ProvisionsTenants;
use Tests\TestCase;

/**
 * Tenant roles & permissions (brief §20, ADM-02): a tenant builds custom roles
 * from the tenant-grantable permission catalogue. Platform permissions can never
 * be granted to a tenant role, and system roles stay read-only.
 */
class TenantRoleManagementTest extends TestCase
{
    use ProvisionsTenants, RefreshDatabase;

    private TenantRoleService $roles;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->roles = app(TenantRoleService::class);
    }

    private function tenant(): Tenant
    {
        return Tenant::where('slug', 'addisgrand')->firstOrFail();
    }

    public function test_grantable_permissions_exclude_platform_plane(): void
    {
        $keys = $this->roles->grantablePermissions()->pluck('key');

        $this->assertTrue($keys->contains('pos.operate'));
        $this->assertFalse($keys->contains(fn ($k) => str_starts_with($k, 'platform.')));
    }

    public function test_custom_role_only_keeps_tenant_permissions(): void
    {
        $tenant = $this->tenant();

        $role = $this->roles->createCustomRole($tenant, 'Night Manager', [
            'pos.operate', 'pms.frontdesk.operate', 'platform.tenants.manage', // platform perm must be dropped
        ]);

        $granted = $role->permissions()->pluck('key');
        $this->assertTrue($granted->contains('pos.operate'));
        $this->assertTrue($granted->contains('pms.frontdesk.operate'));
        $this->assertFalse($granted->contains('platform.tenants.manage'));
        $this->assertFalse($role->is_system);
        $this->assertSame($tenant->id, $role->tenant_id);
    }

    public function test_system_role_cannot_be_edited_or_deleted(): void
    {
        $tenant = $this->tenant();
        $owner = Role::where('tenant_id', $tenant->id)->where('key', 'tenant_owner')->firstOrFail();

        $this->expectException(RuntimeException::class);
        $this->roles->updateCustomRole($tenant, $owner, 'Hacked', []);
    }

    public function test_role_in_use_cannot_be_deleted(): void
    {
        $tenant = $this->tenant();
        $role = $this->roles->createCustomRole($tenant, 'Supervisor', ['pos.operate']);

        // Assign the role to the owner's membership.
        $owner = User::where('email', 'owner@addisgrand.test')->firstOrFail();
        $membership = Membership::where('user_id', $owner->id)->where('tenant_id', $tenant->id)->firstOrFail();
        $membership->roleAssignments()->create(['role_id' => $role->id]);

        $this->expectException(RuntimeException::class);
        $this->roles->deleteCustomRole($tenant, $role);
    }

    public function test_unused_custom_role_is_deleted(): void
    {
        $tenant = $this->tenant();
        $role = $this->roles->createCustomRole($tenant, 'Temp', ['pos.operate']);

        $this->roles->deleteCustomRole($tenant, $role);
        $this->assertDatabaseMissing('roles', ['id' => $role->id]);
    }

    public function test_console_renders_and_owner_can_create_a_role(): void
    {
        $owner = User::where('email', 'owner@addisgrand.test')->firstOrFail();

        $this->actingAs($owner)
            ->get('http://addisgrand.betanor.et/roles')
            ->assertOk()
            ->assertSee('Roles &amp; permissions', false);

        $this->actingAs($owner)
            ->post('http://addisgrand.betanor.et/roles', ['name' => 'Floor Lead', 'permissions' => ['pos.operate']])
            ->assertRedirect();

        $this->assertDatabaseHas('roles', ['tenant_id' => $this->tenant()->id, 'name' => 'Floor Lead', 'is_system' => false]);
    }

    public function test_member_without_permission_is_forbidden(): void
    {
        $waiter = $this->makeMember($this->tenant(), 'waiter', 'waiter@addisgrand.test');

        $this->actingAs($waiter)
            ->get('http://addisgrand.betanor.et/roles')
            ->assertForbidden();
    }
}
