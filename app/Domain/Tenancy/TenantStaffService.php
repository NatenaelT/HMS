<?php

declare(strict_types=1);

namespace App\Domain\Tenancy;

use App\Domain\Access\Audit;
use App\Domain\Access\Models\Role;
use App\Domain\Notifications\NotificationService;
use App\Domain\Tenancy\Models\Membership;
use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Tenant staff & membership administration (brief §19). An identity is global
 * (users table); access is granted only through an ACTIVE membership plus role
 * assignments. This service invites staff, assigns tenant roles, and enables or
 * disables a membership — never a platform role, and only for roles that belong
 * to the acting tenant. All changes are audited.
 */
class TenantStaffService
{
    public function __construct(private readonly NotificationService $notifications) {}

    /** @return Collection<int, Membership> */
    public function staff(Tenant $tenant): Collection
    {
        return Membership::query()
            ->where('tenant_id', $tenant->id)
            ->with(['user', 'roleAssignments.role'])
            ->get()
            ->sortBy(fn (Membership $m) => $m->user?->name)
            ->values();
    }

    /** Roles a tenant may assign: its own tenant roles only. */
    public function assignableRoles(Tenant $tenant): Collection
    {
        return Role::query()->where('tenant_id', $tenant->id)->orderByDesc('is_system')->orderBy('name')->get();
    }

    /**
     * Invite (or re-attach) a person to the tenant and assign roles.
     *
     * @return array{membership: Membership, temp_password: ?string}
     */
    public function invite(Tenant $tenant, string $name, string $email, array $roleIds): array
    {
        $user = User::firstOrNew(['email' => mb_strtolower(trim($email))]);
        $tempPassword = null;
        if (! $user->exists) {
            $tempPassword = Str::password(16);
            $user->fill(['name' => trim($name), 'password' => Hash::make($tempPassword)]);
            $user->save();
        }

        $membership = Membership::firstOrCreate(
            ['user_id' => $user->id, 'tenant_id' => $tenant->id],
            ['status' => 'active'],
        );
        if (! $membership->isActive()) {
            $membership->update(['status' => 'active']);
        }

        $this->setRoles($tenant, $membership, $roleIds);
        Audit::record('tenant.user.invited', $tenant->id, 'membership', (string) $membership->id, null, ['email' => $user->email]);

        $this->notifications->notify($user, 'employee_invitation', "You've been added to {$tenant->name}", [
            'tenant_id' => $tenant->id,
            'level' => 'success',
            'body' => 'An administrator has given you access. Sign in to get started.',
        ]);

        return ['membership' => $membership, 'temp_password' => $tempPassword];
    }

    /** Replace a membership's role assignments with the given tenant roles (tenant-wide scope). */
    public function setRoles(Tenant $tenant, Membership $membership, array $roleIds): void
    {
        $this->assertOwn($tenant, $membership);

        $validIds = Role::query()->where('tenant_id', $tenant->id)->whereIn('id', $roleIds)->pluck('id');

        $membership->roleAssignments()->delete();
        foreach ($validIds as $id) {
            $membership->roleAssignments()->create(['role_id' => $id]);
        }

        Audit::record('tenant.user.roles_updated', $tenant->id, 'membership', (string) $membership->id, null, ['roles' => $validIds->all()]);
    }

    public function deactivate(Tenant $tenant, Membership $membership, ?int $actingUserId): void
    {
        $this->assertOwn($tenant, $membership);
        if ($actingUserId !== null && $membership->user_id === $actingUserId) {
            throw new RuntimeException('You cannot deactivate your own membership.');
        }

        $membership->update(['status' => 'disabled']);
        Audit::record('tenant.user.deactivated', $tenant->id, 'membership', (string) $membership->id);
    }

    public function activate(Tenant $tenant, Membership $membership): void
    {
        $this->assertOwn($tenant, $membership);
        $membership->update(['status' => 'active']);
        Audit::record('tenant.user.activated', $tenant->id, 'membership', (string) $membership->id);
    }

    public function resetPassword(Tenant $tenant, Membership $membership): string
    {
        $this->assertOwn($tenant, $membership);
        $temp = Str::password(16);
        $membership->user->update(['password' => Hash::make($temp)]);
        Audit::record('tenant.user.password_reset', $tenant->id, 'membership', (string) $membership->id);

        return $temp;
    }

    private function assertOwn(Tenant $tenant, Membership $membership): void
    {
        if ($membership->tenant_id !== $tenant->id) {
            throw new RuntimeException('That membership does not belong to this tenant.');
        }
    }
}
