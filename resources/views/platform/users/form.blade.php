@extends('layouts.app')
@section('title', $user->exists ? 'Platform · Edit user' : 'Platform · Invite user')

@php $action = $user->exists ? route('platform.users.update', $user) : route('platform.users.store'); @endphp

@section('content')
    <div class="page-head">
        <div>
            <a class="back-link" href="{{ route('platform.users') }}"><x-icon name="arrow-left" size="15"/> Platform users</a>
            <h1>{{ $user->exists ? 'Edit platform user' : 'Invite platform user' }}</h1>
            @if (! $user->exists)<p class="muted">A temporary password is generated and shown once on save.</p>@endif
        </div>
    </div>

    <form method="POST" action="{{ $action }}" class="card stack" style="max-width:640px">
        @csrf
        @if ($user->exists)@method('PUT')@endif

        @unless ($user->exists)
            <div class="field">
                <label for="name">Name</label>
                <input type="text" id="name" name="name" value="{{ old('name') }}" required>
                @error('name')<div class="hint" style="color:var(--err-fg)">{{ $message }}</div>@enderror
            </div>
            <div class="field">
                <label for="email">Email</label>
                <input type="email" id="email" name="email" value="{{ old('email') }}" required>
                @error('email')<div class="hint" style="color:var(--err-fg)">{{ $message }}</div>@enderror
            </div>
        @else
            <p class="muted">{{ $user->name }} · {{ $user->email }}</p>
        @endunless

        <div class="field">
            <label>Platform roles</label>
            <div class="check-grid">
                @foreach ($roles as $role)
                    <label class="check"><input type="checkbox" name="role_ids[]" value="{{ $role->id }}" @checked(in_array($role->id, old('role_ids', $selected), true))> {{ $role->name }}</label>
                @endforeach
            </div>
            @error('role_ids')<div class="hint" style="color:var(--err-fg)">{{ $message }}</div>@enderror
        </div>

        <div class="btn-row">
            <button type="submit" class="btn btn-accent"><x-icon name="check" size="16"/> {{ $user->exists ? 'Save roles' : 'Invite' }}</button>
            <a class="btn btn-ghost" href="{{ route('platform.users') }}">Cancel</a>
        </div>
    </form>
@endsection
