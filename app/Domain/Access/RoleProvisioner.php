<?php

declare(strict_types=1);

namespace App\Domain\Access;

use App\Domain\Access\Models\Permission;
use App\Domain\Access\Models\Role;
use App\Domain\Tenancy\Models\Tenant;

/**
 * Creates the permission catalogue and system roles from PermissionRegistry.
 * Used by seeders and by tenant onboarding so every tenant gets the same
 * baseline system roles it can then extend with custom roles (ADM-02).
 */
final class RoleProvisioner
{
    public function syncPermissions(): void
    {
        foreach (PermissionRegistry::permissions() as $key => $meta) {
            Permission::updateOrCreate(
                ['key' => $key],
                ['module' => $meta['module'], 'description' => $meta['description']],
            );
        }
    }

    public function provisionPlatformRoles(): void
    {
        foreach (PermissionRegistry::systemRoles() as $key => $def) {
            if (($def['platform'] ?? false) !== true) {
                continue;
            }

            $role = Role::updateOrCreate(
                ['tenant_id' => null, 'key' => $key],
                ['name' => $def['name'], 'is_system' => true, 'scope_level' => $def['scope_level']],
            );

            $this->attach($role, $def['permissions']);
        }
    }

    public function provisionTenantRoles(Tenant $tenant): void
    {
        foreach (PermissionRegistry::systemRoles() as $key => $def) {
            if (($def['platform'] ?? false) === true) {
                continue;
            }

            $role = Role::updateOrCreate(
                ['tenant_id' => $tenant->id, 'key' => $key],
                ['name' => $def['name'], 'is_system' => true, 'scope_level' => $def['scope_level']],
            );

            $this->attach($role, $def['permissions']);
        }
    }

    /** @param array<int, string>|string $permissions */
    private function attach(Role $role, array|string $permissions): void
    {
        $ids = $permissions === '*'
            ? Permission::query()->pluck('id')
            : Permission::query()->whereIn('key', (array) $permissions)->pluck('id');

        $role->permissions()->sync($ids);
    }
}
