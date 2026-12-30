<?php

declare(strict_types=1);

namespace App\Http\Controllers\Tenant;

use App\Domain\Access\AccessManager;
use App\Domain\Tenancy\Models\Membership;
use App\Domain\Tenancy\TenantStaffService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Tenant staff console (brief §19): invite people, assign tenant roles, and
 * enable or disable their access. Gated on tenant.users.manage and scoped to
 * the acting tenant resolved from the host. Never touches platform roles.
 */
class StaffController
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly AccessManager $access,
        private readonly TenantStaffService $staff,
    ) {}

    public function index(): View
    {
        $tenant = $this->authorize();

        return view('tenant.staff.index', [
            'tenant' => $tenant,
            'staff' => $this->staff->staff($tenant),
            'roles' => $this->staff->assignableRoles($tenant),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $tenant = $this->authorize();

        $v = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:160'],
            'role_ids' => ['required', 'array', 'min:1'],
            'role_ids.*' => ['integer'],
        ]);

        $result = $this->staff->invite($tenant, $v['name'], $v['email'], $v['role_ids']);

        $msg = "“{$v['name']}” added to your team.";
        if ($result['temp_password'] !== null) {
            $msg .= " Temporary password: {$result['temp_password']}";
        }

        return redirect()->route('staff.index')->with('status', $msg);
    }

    public function update(Request $request, int $membership): RedirectResponse
    {
        $tenant = $this->authorize();
        $v = $request->validate([
            'role_ids' => ['required', 'array', 'min:1'],
            'role_ids.*' => ['integer'],
        ]);

        $this->staff->setRoles($tenant, $this->find($tenant->id, $membership), $v['role_ids']);

        return redirect()->route('staff.index')->with('status', 'Roles updated.');
    }

    public function deactivate(int $membership): RedirectResponse
    {
        $tenant = $this->authorize();
        try {
            $this->staff->deactivate($tenant, $this->find($tenant->id, $membership), Auth::id());
        } catch (\RuntimeException $e) {
            return back()->withErrors(['staff' => $e->getMessage()]);
        }

        return back()->with('status', 'Access disabled.');
    }

    public function activate(int $membership): RedirectResponse
    {
        $tenant = $this->authorize();
        $this->staff->activate($tenant, $this->find($tenant->id, $membership));

        return back()->with('status', 'Access restored.');
    }

    public function resetPassword(int $membership): RedirectResponse
    {
        $tenant = $this->authorize();
        $temp = $this->staff->resetPassword($tenant, $this->find($tenant->id, $membership));

        return back()->with('status', "Password reset. Temporary password: {$temp}");
    }

    private function find(int $tenantId, int $membershipId): Membership
    {
        return Membership::query()->where('tenant_id', $tenantId)->with('user')->findOrFail($membershipId);
    }

    private function authorize()
    {
        $tenant = $this->context->tenant();
        abort_if($tenant === null, 404);
        abort_unless($this->access->tenantAllows(Auth::user(), $tenant, 'tenant.users.manage'), 403);

        return $tenant;
    }
}
