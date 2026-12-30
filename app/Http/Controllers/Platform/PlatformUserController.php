<?php

declare(strict_types=1);

namespace App\Http\Controllers\Platform;

use App\Domain\Access\AccessManager;
use App\Domain\Access\Audit;
use App\Domain\Access\Models\Role;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Platform staff management (brief §14). Betanor-internal employees, their
 * platform roles, invitations, password reset and deactivation. Guarded by
 * platform.users.manage (held only by the super admin) — a high-risk operation.
 */
class PlatformUserController
{
    public function __construct(private readonly AccessManager $access) {}

    public function index(): View
    {
        $this->authorize();

        return view('platform.users.index', [
            'users' => User::where('is_platform_staff', true)->with('platformRoles')->orderBy('name')->get(),
            'inactive' => User::where('is_platform_staff', false)->whereHas('platformRoles')->with('platformRoles')->orderBy('name')->get(),
            'roles' => $this->platformRoles(),
        ]);
    }

    public function create(): View
    {
        $this->authorize();

        return view('platform.users.form', ['user' => new User, 'roles' => $this->platformRoles(), 'selected' => []]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorize();

        $v = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:160'],
            'role_ids' => ['required', 'array', 'min:1'],
            'role_ids.*' => ['integer', Rule::in($this->platformRoles()->pluck('id')->all())],
        ]);

        $user = User::firstOrNew(['email' => $v['email']]);
        $tempPassword = null;
        if (! $user->exists) {
            $tempPassword = Str::password(16);
            $user->fill(['name' => $v['name'], 'password' => Hash::make($tempPassword)]);
        }
        $user->is_platform_staff = true;
        $user->save();
        $user->platformRoles()->syncWithoutDetaching($v['role_ids']);

        Audit::record('platform.user.invited', null, 'user', (string) $user->id, null, ['email' => $user->email]);

        $msg = "Platform user “{$user->name}” invited.";
        if ($tempPassword !== null) {
            $msg .= " Temporary password: {$tempPassword}";
        }

        return redirect()->route('platform.users')->with('status', $msg);
    }

    public function edit(User $user): View
    {
        $this->authorize();

        return view('platform.users.form', [
            'user' => $user,
            'roles' => $this->platformRoles(),
            'selected' => $user->platformRoles->pluck('id')->all(),
        ]);
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $this->authorize();

        $v = $request->validate([
            'role_ids' => ['required', 'array', 'min:1'],
            'role_ids.*' => ['integer', Rule::in($this->platformRoles()->pluck('id')->all())],
        ]);

        $user->platformRoles()->sync($v['role_ids']);
        Audit::record('platform.user.roles_updated', null, 'user', (string) $user->id);

        return redirect()->route('platform.users')->with('status', "Roles updated for “{$user->name}”.");
    }

    public function deactivate(User $user): RedirectResponse
    {
        $this->authorize();
        abort_if($user->id === Auth::id(), 422, 'You cannot deactivate your own account.');

        $user->update(['is_platform_staff' => false]);
        Audit::record('platform.user.deactivated', null, 'user', (string) $user->id);

        return back()->with('status', "“{$user->name}” deactivated.");
    }

    public function activate(User $user): RedirectResponse
    {
        $this->authorize();
        $user->update(['is_platform_staff' => true]);
        Audit::record('platform.user.activated', null, 'user', (string) $user->id);

        return back()->with('status', "“{$user->name}” reactivated.");
    }

    public function resetPassword(User $user): RedirectResponse
    {
        $this->authorize();

        $temp = Str::password(16);
        $user->update(['password' => Hash::make($temp)]);
        Audit::record('platform.user.password_reset', null, 'user', (string) $user->id);

        return back()->with('status', "Password reset for “{$user->name}”. Temporary password: {$temp}");
    }

    private function authorize(): void
    {
        abort_unless($this->access->platformAllows(Auth::user(), 'platform.users.manage'), 403);
    }

    /** @return Collection<int, Role> */
    private function platformRoles()
    {
        return Role::whereNull('tenant_id')->orderBy('name')->get();
    }
}
