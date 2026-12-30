<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Access\AccessManager;
use App\Domain\Access\Models\Role;
use App\Domain\Tenancy\Models\Membership;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\TenantStaffService;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\Concerns\ProvisionsTenants;
use Tests\TestCase;

/**
 * Tenant staff & memberships (brief §19, ADM-02/NFR-03): invite staff, assign
 * tenant roles, and enable/disable access. Access is granted only through an
 * active membership, roles are tenant-scoped, and no one can lock themselves out.
 */
class TenantStaffManagementTest extends TestCase
{
    use ProvisionsTenants, RefreshDatabase;

    private TenantStaffService $staff;

    private AccessManager $access;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->staff = app(TenantStaffService::class);
        $this->access = app(AccessManager::class);
    }

    private function tenant(): Tenant
    {
        return Tenant::where('slug', 'addisgrand')->firstOrFail();
    }

    private function roleId(Tenant $tenant, string $key): int
    {
        return Role::where('tenant_id', $tenant->id)->where('key', $key)->firstOrFail()->id;
    }

    public function test_invite_creates_user_membership_and_grants_role_access(): void
    {
        $tenant = $this->tenant();
        $result = $this->staff->invite($tenant, 'Meron Alemu', 'meron@addisgrand.test', [$this->roleId($tenant, 'front_desk')]);

        $this->assertNotNull($result['temp_password']); // brand-new user
        $user = User::where('email', 'meron@addisgrand.test')->firstOrFail();
        $this->assertDatabaseHas('memberships', ['user_id' => $user->id, 'tenant_id' => $tenant->id, 'status' => 'active']);

        // The assigned role's permission is now effective for the user.
        $this->assertTrue($this->access->tenantAllows($user, $tenant, 'pms.frontdesk.operate'));
    }

    public function test_only_tenant_roles_can_be_assigned(): void
    {
        $tenant = $this->tenant();
        $platformRole = Role::whereNull('tenant_id')->firstOrFail();
        $result = $this->staff->invite($tenant, 'Bad Actor', 'bad@addisgrand.test', [$platformRole->id]);

        // The platform role id is silently dropped — no assignment created.
        $this->assertSame(0, $result['membership']->roleAssignments()->count());
    }

    public function test_disabling_a_membership_revokes_access(): void
    {
        $tenant = $this->tenant();
        $this->staff->invite($tenant, 'Sara T', 'sara@addisgrand.test', [$this->roleId($tenant, 'front_desk')]);
        $user = User::where('email', 'sara@addisgrand.test')->firstOrFail();
        $membership = Membership::where('user_id', $user->id)->where('tenant_id', $tenant->id)->firstOrFail();

        $this->assertTrue($this->access->tenantAllows($user, $tenant, 'pms.frontdesk.operate'));

        $this->staff->deactivate($tenant, $membership, actingUserId: null);
        $this->assertFalse($this->access->tenantAllows($user->fresh(), $tenant, 'pms.frontdesk.operate'));
    }

    public function test_cannot_deactivate_your_own_membership(): void
    {
        $tenant = $this->tenant();
        $owner = User::where('email', 'owner@addisgrand.test')->firstOrFail();
        $membership = Membership::where('user_id', $owner->id)->where('tenant_id', $tenant->id)->firstOrFail();

        $this->expectException(RuntimeException::class);
        $this->staff->deactivate($tenant, $membership, actingUserId: $owner->id);
    }

    public function test_console_renders_and_owner_can_invite(): void
    {
        $owner = User::where('email', 'owner@addisgrand.test')->firstOrFail();

        $this->actingAs($owner)->get('http://addisgrand.betanor.et/staff')->assertOk()->assertSee('Team &amp; staff', false);

        $this->actingAs($owner)->post('http://addisgrand.betanor.et/staff', [
            'name' => 'New Hire', 'email' => 'newhire@addisgrand.test', 'role_ids' => [$this->roleId($this->tenant(), 'cashier')],
        ])->assertRedirect();

        $this->assertDatabaseHas('users', ['email' => 'newhire@addisgrand.test']);
    }

    public function test_member_without_permission_is_forbidden(): void
    {
        $waiter = $this->makeMember($this->tenant(), 'waiter', 'waiter@addisgrand.test');

        $this->actingAs($waiter)->get('http://addisgrand.betanor.et/staff')->assertForbidden();
    }
}
