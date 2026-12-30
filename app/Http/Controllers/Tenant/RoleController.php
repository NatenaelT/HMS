<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Domain\Access\AccessManager;
use App\Domain\Access\Models\Role;
use App\Domain\Access\TenantRoleService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Tenant roles & permissions console (brief §20). Lists the tenant's system and
 * custom roles and lets an admin create, edit and remove custom roles from the
 * tenant-grantable permission catalogue. Gated on tenant.roles.manage; scoped to
 * the acting tenant resolved from the host.
 */
class RoleController
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly AccessManager $access,
        private readonly TenantRoleService $roles,
    ) {}

    public function index(): View
    {
        $tenant = $this->authorize();

        return view('tenant.roles.index', [
            'tenant' => $tenant,
            'roles' => $this->roles->rolesForTenant($tenant),
            'permissionsByModule' => $this->roles->grantableByModule(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $tenant = $this->authorize();
        $data = $this->validatePayload($request);

        $this->roles->createCustomRole($tenant, $data['name'], $data['permissions'] ?? [], $data['scope_level'] ?? 'tenant');

        return redirect()->route('roles.index')->with('status', 'Role created.');
    }

    public function update(Request $request, int $role): RedirectResponse
    {
        $tenant = $this->authorize();
        $data = $this->validatePayload($request);
        $model = $this->findTenantRole($tenant->id, $role);

        $this->roles->updateCustomRole($tenant, $model, $data['name'], $data['permissions'] ?? []);

        return redirect()->route('roles.index')->with('status', 'Role updated.');
    }

    public function destroy(int $role): RedirectResponse
    {
        $tenant = $this->authorize();
        $model = $this->findTenantRole($tenant->id, $role);

        try {
            $this->roles->deleteCustomRole($tenant, $model);
        } catch (\RuntimeException $e) {
            return back()->withErrors(['role' => $e->getMessage()]);
        }

        return redirect()->route('roles.index')->with('status', 'Role removed.');
    }

    /** @return array{name: string, scope_level?: string, permissions?: array<int,string>} */
    private function validatePayload(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'scope_level' => ['nullable', 'in:tenant,property,outlet'],
            'permissions' => ['array'],
            'permissions.*' => ['string'],
        ]);
    }

    private function findTenantRole(int $tenantId, int $roleId): Role
    {
        return Role::query()->where('tenant_id', $tenantId)->findOrFail($roleId);
    }

    private function authorize()
    {
        $tenant = $this->context->tenant();
        abort_if($tenant === null, 404);
        abort_unless($this->access->tenantAllows(Auth::user(), $tenant, 'tenant.roles.manage'), 403);

        return $tenant;
    }
}
