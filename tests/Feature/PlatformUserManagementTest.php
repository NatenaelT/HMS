<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Access\AccessManager;
use App\Domain\Access\Models\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Platform staff management (brief §14). Covers the seeded platform roles,
 * invitation, role updates, deactivation (revokes platform access), password
 * reset, self-deactivation guard and cross-privilege protection (AT-01, AT-22).
 */
class PlatformUserManagementTest extends TestCase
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

    private function role(string $key): Role
    {
        return Role::whereNull('tenant_id')->where('key', $key)->firstOrFail();
    }

    public function test_the_brief_platform_roles_are_provisioned(): void
    {
        foreach (['platform_admin', 'billing_officer', 'sales_officer', 'support_officer', 'content_manager', 'platform_auditor'] as $key) {
            $this->assertTrue(Role::whereNull('tenant_id')->where('key', $key)->exists(), "$key seeded");
        }
    }

    public function test_admin_invites_a_platform_user(): void
    {
        $this->actingAs($this->admin())
            ->post($this->adminBase.'/platform/users', [
                'name' => 'Sara Billing',
                'email' => 'sara@betanor.test',
                'role_ids' => [$this->role('billing_officer')->id],
            ])
            ->assertRedirect();

        $user = User::where('email', 'sara@betanor.test')->firstOrFail();
        $this->assertTrue($user->is_platform_staff);
        $this->assertTrue($user->platformRoles()->where('key', 'billing_officer')->exists());
        $this->assertDatabaseHas('audit_events', ['action' => 'platform.user.invited']);

        // The invited billing officer can see billing but not manage staff.
        $access = app(AccessManager::class);
        $this->assertTrue($access->platformAllows($user->fresh(), 'billing.view'));
        $this->assertFalse($access->platformAllows($user->fresh(), 'platform.users.manage'));
    }

    public function test_deactivation_revokes_platform_access_and_can_be_reversed(): void
    {
        $this->actingAs($this->admin())->post($this->adminBase.'/platform/users', [
            'name' => 'Temp Staff', 'email' => 'temp@betanor.test', 'role_ids' => [$this->role('billing_officer')->id],
        ])->assertRedirect();
        $user = User::where('email', 'temp@betanor.test')->firstOrFail();
        $access = app(AccessManager::class);

        $this->actingAs($this->admin())->post($this->adminBase.'/platform/users/'.$user->id.'/deactivate')->assertRedirect();
        $this->assertFalse($user->fresh()->is_platform_staff);
        $this->assertFalse($access->platformAllows($user->fresh(), 'billing.view'));

        $this->actingAs($this->admin())->post($this->adminBase.'/platform/users/'.$user->id.'/activate')->assertRedirect();
        $this->assertTrue($access->platformAllows($user->fresh(), 'billing.view'));
    }

    public function test_admin_cannot_deactivate_self(): void
    {
        $this->actingAs($this->admin())
            ->post($this->adminBase.'/platform/users/'.$this->admin()->id.'/deactivate')
            ->assertStatus(422);
        $this->assertTrue($this->admin()->fresh()->is_platform_staff);
    }

    public function test_password_reset_changes_the_hash(): void
    {
        $this->actingAs($this->admin())->post($this->adminBase.'/platform/users', [
            'name' => 'Reset Me', 'email' => 'reset@betanor.test', 'role_ids' => [$this->role('support_officer')->id],
        ])->assertRedirect();
        $user = User::where('email', 'reset@betanor.test')->firstOrFail();
        $before = $user->password;

        $this->actingAs($this->admin())->post($this->adminBase.'/platform/users/'.$user->id.'/reset-password')->assertRedirect();
        $this->assertNotSame($before, $user->fresh()->password);
        $this->assertDatabaseHas('audit_events', ['action' => 'platform.user.password_reset']);
    }

    public function test_pages_render(): void
    {
        $this->actingAs($this->admin())->get($this->adminBase.'/platform/users')->assertOk()->assertSee('Platform users');
        $this->actingAs($this->admin())->get($this->adminBase.'/platform/users/create')->assertOk()->assertSee('Invite platform user');
    }

    public function test_only_super_admin_manages_staff(): void
    {
        $this->actingAs($this->tenantOwner())->get($this->adminBase.'/platform/users')->assertForbidden();

        // A billing officer is platform staff but lacks users.manage.
        $this->actingAs($this->admin())->post($this->adminBase.'/platform/users', [
            'name' => 'Billing Only', 'email' => 'bo@betanor.test', 'role_ids' => [$this->role('billing_officer')->id],
        ])->assertRedirect();
        $bo = User::where('email', 'bo@betanor.test')->firstOrFail();
        $this->actingAs($bo)->get($this->adminBase.'/platform/users')->assertForbidden();
    }
}
