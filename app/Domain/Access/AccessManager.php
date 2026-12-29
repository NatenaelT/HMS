<?php

declare(strict_types=1);

namespace App\Domain\Access;

use App\Domain\Tenancy\Models\Membership;
use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Resolves a user's effective permissions.
 *
 * Platform permissions come from platform roles (membership-independent).
 * Tenant permissions come from role assignments on the user's ACTIVE, enabled
 * membership in the given tenant. Deny by default: no membership, disabled
 * membership, or no matching assignment => no access (SRS §3.1, NFR-03).
 */
final class AccessManager
{
    /** Does the user hold a platform-level permission? */
    public function platformAllows(User $user, string $permission): bool
    {
        if (! $user->is_platform_staff) {
            return false; // deny by default: only platform staff hold platform roles
        }

        $perms = $this->platformPermissions($user);

        return $perms->contains('*') || $perms->contains($permission);
    }

    /** Does the user hold a tenant permission within the given tenant? */
    public function tenantAllows(User $user, Tenant $tenant, string $permission, ?string $scopeType = null, ?int $scopeId = null): bool
    {
        $membership = Membership::query()
            ->where('user_id', $user->id)
            ->where('tenant_id', $tenant->id)
            ->where('status', 'active')
            ->first();

        if ($membership === null) {
            return false; // deny by default
        }

        $assignments = $membership->roleAssignments()->with('role.permissions')->get();

        foreach ($assignments as $assignment) {
            // Scope filter: a scoped assignment only grants within its scope.
            if ($scopeType !== null && $assignment->scope_type !== null) {
                if ($assignment->scope_type !== $scopeType || (int) $assignment->scope_id !== (int) $scopeId) {
                    continue;
                }
            }

            foreach ($assignment->role->permissions as $perm) {
                if ($perm->key === $permission) {
                    return true;
                }
            }
        }

        return false;
    }

    /** @return Collection<int, string> */
    private function platformPermissions(User $user): Collection
    {
        return $user->platformRoles()
            ->with('permissions')
            ->get()
            ->flatMap(fn ($role) => $role->permissions->pluck('key'))
            ->unique()
            ->values();
    }
}
