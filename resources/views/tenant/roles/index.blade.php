@extends('layouts.app')
@section('title', 'Roles & permissions')

@section('content')
    <div class="card card--hero">
        <h1>Roles &amp; permissions</h1>
        <p class="muted">Decide what each group of staff at {{ $tenant->name }} can do. Built-in roles can’t be changed, but you can create your own and pick exactly which permissions they grant.</p>
    </div>

    <x-help area="tenant.roles" />

    @if (session('status'))<div class="alert alert--ok">{{ session('status') }}</div>@endif
    @if ($errors->any())<div class="alert alert--err">{{ $errors->first() }}</div>@endif

    {{-- Existing roles --}}
    <div class="card stack">
        <h2>Your roles</h2>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Role</th><th>Type</th><th>People</th><th>Permissions</th><th></th></tr></thead>
                <tbody>
                    @foreach ($roles as $role)
                        <tr>
                            <td><strong>{{ $role->name }}</strong><div class="muted small">{{ $role->scope_level }}</div></td>
                            <td>
                                @if ($role->is_system)<span class="badge badge--muted">Built-in</span>
                                @else<span class="badge badge--info">Custom</span>@endif
                            </td>
                            <td>{{ $role->members_count }}</td>
                            <td class="small muted">{{ $role->permissions->count() }} permission{{ $role->permissions->count() === 1 ? '' : 's' }}</td>
                            <td class="num">
                                @unless ($role->is_system)
                                    <details>
                                        <summary class="btn btn-ghost btn-sm">Edit</summary>
                                        <form method="POST" action="{{ route('roles.update', $role->id) }}" class="stack" style="margin-top:10px;text-align:left">
                                            @csrf @method('PUT')
                                            <div class="field"><label>Name</label><input type="text" name="name" value="{{ $role->name }}" required></div>
                                            @include('tenant.roles._permissions', ['selected' => $role->permissions->pluck('key')->all()])
                                            <div class="btn-row">
                                                <button class="btn btn-accent btn-sm">Save changes</button>
                                            </div>
                                        </form>
                                        <form method="POST" action="{{ route('roles.destroy', $role->id) }}" onsubmit="return confirm('Remove this role?')" style="margin-top:6px">
                                            @csrf @method('DELETE')
                                            <button class="btn btn-ghost btn-sm">Delete role</button>
                                        </form>
                                    </details>
                                @endunless
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    {{-- New custom role --}}
    <div class="card stack">
        <h2>Create a custom role</h2>
        <form method="POST" action="{{ route('roles.store') }}" class="stack">
            @csrf
            <div class="form-row">
                <div class="field"><label for="name">Role name</label><input type="text" id="name" name="name" placeholder="e.g. Night Manager" required></div>
                <div class="field">
                    <label for="scope_level">Scope</label>
                    <select id="scope_level" name="scope_level">
                        <option value="tenant">Whole business</option>
                        <option value="property">Single property</option>
                        <option value="outlet">Single outlet</option>
                    </select>
                </div>
            </div>
            @include('tenant.roles._permissions', ['selected' => []])
            <div class="btn-row"><button class="btn btn-accent"><x-icon name="plus" size="16"/> Create role</button></div>
        </form>
    </div>
@endsection
