@extends('layouts.app')
@section('title', 'Team & staff')

@section('content')
    <div class="card card--hero">
        <h1>Team &amp; staff</h1>
        <p class="muted">Invite the people who work at {{ $tenant->name }}, give them a role, and switch their access on or off. A role decides what each person can see and do.</p>
    </div>

    <x-help area="tenant.staff" />

    @if (session('status'))<div class="alert alert--ok">{{ session('status') }}</div>@endif
    @if ($errors->any())<div class="alert alert--err">{{ $errors->first() }}</div>@endif

    <div class="card stack">
        <h2>Your team</h2>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Person</th><th>Roles</th><th>Access</th><th></th></tr></thead>
                <tbody>
                    @forelse ($staff as $member)
                        @php $assigned = $member->roleAssignments->pluck('role_id')->all(); @endphp
                        <tr>
                            <td><strong>{{ $member->user?->name }}</strong><div class="muted small">{{ $member->user?->email }}</div></td>
                            <td class="small">
                                @forelse ($member->roleAssignments as $a)<span class="badge badge--muted">{{ $a->role?->name }}</span> @empty<span class="muted">No role</span>@endforelse
                            </td>
                            <td>
                                @if ($member->isActive())<span class="badge badge--ok">Active</span>
                                @else<span class="badge badge--muted">Disabled</span>@endif
                            </td>
                            <td class="num">
                                <details>
                                    <summary class="btn btn-ghost btn-sm">Manage</summary>
                                    <div class="stack" style="margin-top:10px;text-align:left">
                                        <form method="POST" action="{{ route('staff.update', $member->id) }}" class="stack">
                                            @csrf @method('PUT')
                                            <label class="muted small">Roles</label>
                                            @foreach ($roles as $role)
                                                <label class="perm-option"><input type="checkbox" name="role_ids[]" value="{{ $role->id }}" @checked(in_array($role->id, $assigned, true))> <span>{{ $role->name }}</span></label>
                                            @endforeach
                                            <div class="btn-row"><button class="btn btn-accent btn-sm">Save roles</button></div>
                                        </form>
                                        <div class="btn-row">
                                            @if ($member->isActive())
                                                <form method="POST" action="{{ route('staff.deactivate', $member->id) }}">@csrf<button class="btn btn-ghost btn-sm">Disable access</button></form>
                                            @else
                                                <form method="POST" action="{{ route('staff.activate', $member->id) }}">@csrf<button class="btn btn-ghost btn-sm">Restore access</button></form>
                                            @endif
                                            <form method="POST" action="{{ route('staff.reset', $member->id) }}" onsubmit="return confirm('Reset this person’s password?')">@csrf<button class="btn btn-ghost btn-sm">Reset password</button></form>
                                        </div>
                                    </div>
                                </details>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="muted">No team members yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="card stack">
        <h2>Invite someone</h2>
        <form method="POST" action="{{ route('staff.store') }}" class="stack">
            @csrf
            <div class="form-row">
                <div class="field"><label for="name">Name</label><input type="text" id="name" name="name" required></div>
                <div class="field"><label for="email">Email</label><input type="email" id="email" name="email" required></div>
            </div>
            <div>
                <label class="muted small">Roles</label>
                <div class="perm-grid">
                    @foreach ($roles as $role)
                        <label class="perm-option"><input type="checkbox" name="role_ids[]" value="{{ $role->id }}"> <span>{{ $role->name }} @if($role->is_system)<span class="muted small">(built-in)</span>@endif</span></label>
                    @endforeach
                </div>
            </div>
            <div class="btn-row"><button class="btn btn-accent"><x-icon name="plus" size="16"/> Send invite</button></div>
        </form>
        <p class="hint">If this is a brand-new person, we’ll create their login and show a one-time temporary password for you to pass on securely.</p>
    </div>
@endsection
