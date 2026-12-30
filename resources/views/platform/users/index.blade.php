@extends('layouts.app')
@section('title', 'Platform · Users')

@section('content')
    <div class="page-head">
        <div>
            <h1>Platform users</h1>
            <p class="muted">Betanor internal staff and their platform roles.</p>
        </div>
        <a class="btn btn-accent" href="{{ route('platform.users.create') }}"><x-icon name="plus" size="16"/> Invite user</a>
    </div>

    <x-help area="platform.users" />

    <div class="card stack">
        <h2>Active staff</h2>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Name</th><th>Email</th><th>Roles</th><th></th></tr></thead>
                <tbody>
                @forelse ($users as $user)
                    <tr>
                        <td><strong>{{ $user->name }}</strong></td>
                        <td class="small">{{ $user->email }}</td>
                        <td class="small">@foreach ($user->platformRoles as $r)<span class="badge badge--info">{{ $r->name }}</span> @endforeach</td>
                        <td class="num">
                            <div class="btn-row">
                                <a class="btn btn-ghost btn-sm" href="{{ route('platform.users.edit', $user) }}"><x-icon name="edit" size="14"/></a>
                                <form method="POST" action="{{ route('platform.users.reset', $user) }}">@csrf<button class="btn btn-ghost btn-sm" type="submit">Reset password</button></form>
                                <form method="POST" action="{{ route('platform.users.deactivate', $user) }}">@csrf<button class="btn btn-ghost btn-sm" type="submit"><x-icon name="pause" size="14"/></button></form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="muted">No active platform staff.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>

    @if ($inactive->isNotEmpty())
        <div class="card stack">
            <h2>Deactivated</h2>
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Name</th><th>Email</th><th></th></tr></thead>
                    <tbody>
                    @foreach ($inactive as $user)
                        <tr>
                            <td>{{ $user->name }}</td>
                            <td class="small">{{ $user->email }}</td>
                            <td class="num"><form method="POST" action="{{ route('platform.users.activate', $user) }}">@csrf<button class="btn btn-ghost btn-sm" type="submit"><x-icon name="play" size="14"/> Reactivate</button></form></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
@endsection
