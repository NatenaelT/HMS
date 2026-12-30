<?php

declare(strict_types=1);

namespace App\Domain\Access;

use App\Domain\Access\Models\Permission;
use App\Domain\Access\Models\Role;
use App\Domain\Tenancy\Models\Tenant;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

/**
 * Tenant-facing role & permission administration (brief §20, ADM-02). A tenant
 * sees its system roles (read-only) and may create custom roles, but only from
 * the permissions a tenant is allowed to hold — platform.* permissions can
 * never be granted to a tenant role. All changes are audited.
 */
class TenantRoleService
{
    /** Permissions a tenant may grant: everything that is not a platform-plane permission. */
    public function grantablePermissions(): Collection
    {
        return Permission::query()
            ->where('key', 'not like', 'platform.%')
            ->orderBy('module')
            ->orderBy('key')
            ->get();
    }

    /** @return Collection<string, Collection<int, Permission>> grouped by module */
    public function grantableByModule(): Collection
    {
        return $this->grantablePermissions()->groupBy('module');
    }

    /** Roles for a tenant with permission keys and how many memberships hold each. */
    public function rolesForTenant(Tenant $tenant): Collection
    {
        return Role::query()
            ->where('tenant_id', $tenant->id)
            ->with('permissions')
            ->withCount(['assignments as members_count'])
            ->orderByDesc('is_system')
            ->orderBy('name')
            ->get();
    }

    public function createCustomRole(Tenant $tenant, string $name, array $permissionKeys, string $scopeLevel = 'tenant'): Role
    {
        $name = trim($name);
        if ($name === '') {
            throw new InvalidArgumentException('A role name is required.');
        }

        $key = $this->uniqueKey($tenant, $name);
        $role = Role::create([
            'tenant_id' => $tenant->id,
            'key' => $key,
            'name' => $name,
            'is_system' => false,
            'scope_level' => in_array($scopeLevel, ['tenant', 'property', 'outlet'], true) ? $scopeLevel : 'tenant',
        ]);

        $this->syncPermissions($role, $permissionKeys);
        Audit::record('access.role.created', $tenant->id, 'role', (string) $role->id, null, ['name' => $name, 'permissions' => array_values($permissionKeys)]);

        return $role;
    }

    public function updateCustomRole(Tenant $tenant, Role $role, string $name, array $permissionKeys): Role
    {
        $this->assertEditable($tenant, $role);

        $name = trim($name);
        if ($name !== '') {
            $role->name = $name;
            $role->save();
        }

        $this->syncPermissions($role, $permissionKeys);
        Audit::record('access.role.updated', $tenant->id, 'role', (string) $role->id, null, ['name' => $role->name, 'permissions' => array_values($permissionKeys)]);

        return $role;
    }

    public function deleteCustomRole(Tenant $tenant, Role $role): void
    {
        $this->assertEditable($tenant, $role);

        if ($role->assignments()->exists()) {
            throw new RuntimeException('This role is still assigned to one or more people. Reassign them first.');
        }

        $id = $role->id;
        $role->permissions()->detach();
        $role->delete();
        Audit::record('access.role.deleted', $tenant->id, 'role', (string) $id);
    }

    /** Only tenant permissions are ever synced; platform.* keys are dropped. */
    private function syncPermissions(Role $role, array $permissionKeys): void
    {
        $ids = Permission::query()
            ->whereIn('key', $permissionKeys)
            ->where('key', 'not like', 'platform.%')
            ->pluck('id');

        $role->permissions()->sync($ids);
    }

    private function assertEditable(Tenant $tenant, Role $role): void
    {
        if ($role->tenant_id !== $tenant->id) {
            throw new RuntimeException('That role does not belong to this tenant.');
        }
        if ($role->is_system) {
            throw new RuntimeException('System roles cannot be changed.');
        }
    }

    private function uniqueKey(Tenant $tenant, string $name): string
    {
        $base = 'custom_'.Str::slug($name, '_');
        $key = $base;
        $n = 1;
        while (Role::query()->where('tenant_id', $tenant->id)->where('key', $key)->exists()) {
            $key = $base.'_'.(++$n);
        }

        return $key;
    }
}
