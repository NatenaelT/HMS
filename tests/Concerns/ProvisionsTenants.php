<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Domain\Access\Models\Role;
use App\Domain\Access\RoleProvisioner;
use App\Domain\Tenancy\Models\Membership;
use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\Hash;

trait ProvisionsTenants
{
    protected function makeTenant(string $slug, array $overrides = []): Tenant
    {
        $tenant = Tenant::create(array_merge([
            'slug' => $slug,
            'name' => ucfirst($slug),
            'timezone' => 'Africa/Addis_Ababa',
            'currency' => 'ETB',
            'default_locale' => 'en',
            'enabled_locales' => ['en', 'am'],
            'status' => 'active',
        ], $overrides));

        app(RoleProvisioner::class)->syncPermissions();
        app(RoleProvisioner::class)->provisionTenantRoles($tenant);

        return $tenant;
    }

    protected function makeMember(Tenant $tenant, string $roleKey = 'tenant_owner', ?string $email = null): User
    {
        $user = User::create([
            'name' => 'Member '.($email ?? $tenant->slug),
            'email' => $email ?? ('member+'.$tenant->slug.'@betanor.test'),
            'password' => Hash::make('password'),
        ]);

        $membership = Membership::create(['user_id' => $user->id, 'tenant_id' => $tenant->id, 'status' => 'active']);

        $role = Role::where('tenant_id', $tenant->id)->where('key', $roleKey)->first();
        if ($role) {
            $membership->roleAssignments()->create(['role_id' => $role->id]);
        }

        return $user;
    }

    protected function withinTenant(Tenant $tenant, callable $fn): mixed
    {
        return app(TenantContext::class)->withTenant($tenant, $fn);
    }
}
