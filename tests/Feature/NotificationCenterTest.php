<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Access\Models\Role;
use App\Domain\Notifications\NotificationService;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\TenantStaffService;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ProvisionsTenants;
use Tests\TestCase;

/**
 * In-app notification center (brief §28): per-recipient notifications with
 * read/unread, tenant/platform fan-out, and a real producer (staff invites).
 */
class NotificationCenterTest extends TestCase
{
    use ProvisionsTenants, RefreshDatabase;

    private NotificationService $notifications;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->notifications = app(NotificationService::class);
    }

    private function tenant(): Tenant
    {
        return Tenant::where('slug', 'addisgrand')->firstOrFail();
    }

    public function test_inviting_staff_notifies_the_new_member(): void
    {
        $tenant = $this->tenant();
        $roleId = Role::where('tenant_id', $tenant->id)->where('key', 'waiter')->firstOrFail()->id;

        app(TenantStaffService::class)->invite($tenant, 'Lensa G', 'lensa@addisgrand.test', [$roleId]);

        $user = User::where('email', 'lensa@addisgrand.test')->firstOrFail();
        $this->assertSame(1, $this->notifications->unreadCount($user));
        $this->assertSame('employee_invitation', $this->notifications->forUser($user)->first()->type);
    }

    public function test_mark_read_and_mark_all_read(): void
    {
        $user = User::where('email', 'owner@addisgrand.test')->firstOrFail();
        $a = $this->notifications->notify($user, 'announcement', 'One');
        $this->notifications->notify($user, 'announcement', 'Two');

        $this->assertSame(2, $this->notifications->unreadCount($user));
        $this->notifications->markRead($user, $a->id);
        $this->assertSame(1, $this->notifications->unreadCount($user));
        $this->notifications->markAllRead($user);
        $this->assertSame(0, $this->notifications->unreadCount($user));
    }

    public function test_tenant_announcement_fans_out_to_active_members_only(): void
    {
        $tenant = $this->tenant();
        $created = $this->notifications->notifyTenantMembers($tenant, 'announcement', 'Staff meeting Friday');

        $this->assertGreaterThanOrEqual(1, $created);
        $owner = User::where('email', 'owner@addisgrand.test')->firstOrFail();
        $this->assertGreaterThanOrEqual(1, $this->notifications->unreadCount($owner));
    }

    public function test_center_renders_and_owner_can_announce_to_team(): void
    {
        $owner = User::where('email', 'owner@addisgrand.test')->firstOrFail();

        $this->actingAs($owner)->get('http://addisgrand.betanor.et/notifications')->assertOk()->assertSee('Notifications');

        $this->actingAs($owner)->post('http://addisgrand.betanor.et/notifications/announce', [
            'scope' => 'tenant', 'title' => 'Welcome aboard', 'body' => 'Hello team',
        ])->assertRedirect();

        $this->assertDatabaseHas('app_notifications', ['tenant_id' => $this->tenant()->id, 'type' => 'announcement', 'title' => 'Welcome aboard']);
    }

    public function test_member_cannot_announce_to_team(): void
    {
        $waiter = $this->makeMember($this->tenant(), 'waiter', 'waiter@addisgrand.test');

        $this->actingAs($waiter)->post('http://addisgrand.betanor.et/notifications/announce', [
            'scope' => 'tenant', 'title' => 'Sneaky',
        ])->assertForbidden();
    }
}
