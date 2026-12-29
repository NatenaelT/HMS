@extends('layouts.auth')
@section('title', 'Create your workspace · Betanor Hospitality')

@section('aside')
    <ul class="auth-aside__points">
        <li><x-icon name="sparkle" size="20"/> Set up your hotel or restaurant in minutes</li>
        <li><x-icon name="domains" size="20"/> Your own branded subdomain, instantly</li>
        <li><x-icon name="plans" size="20"/> Start free — pick a plan when you're ready</li>
    </ul>
@endsection

@section('form')
    <div class="card stack">
        <div>
            <h1 style="margin-bottom:2px">Create your workspace</h1>
            <p class="muted">One account to run your whole business.</p>
        </div>
        <form method="POST" action="{{ route('register.store') }}" class="stack">
            @csrf
            <div class="field">
                <label for="business_name">Business name</label>
                <input id="business_name" type="text" name="business_name" value="{{ old('business_name') }}" required autofocus placeholder="Blue Nile Resort">
                @error('business_name')<div class="hint" style="color:var(--err-fg)">{{ $message }}</div>@enderror
            </div>
            <div class="field">
                <label for="slug">Workspace address <span class="muted">(optional)</span></label>
                <div class="input-affix">
                    <input id="slug" type="text" name="slug" value="{{ old('slug') }}" placeholder="bluenile" pattern="[a-z0-9-]*">
                    <span class="input-affix__suffix">.{{ config('betanor.root_domain') }}</span>
                </div>
                @error('slug')<div class="hint" style="color:var(--err-fg)">{{ $message }}</div>@enderror
            </div>
            <hr class="rule">
            <div class="field">
                <label for="owner_name">Your name</label>
                <input id="owner_name" type="text" name="owner_name" value="{{ old('owner_name') }}" required placeholder="Hanna Bekele">
                @error('owner_name')<div class="hint" style="color:var(--err-fg)">{{ $message }}</div>@enderror
            </div>
            <div class="field">
                <label for="owner_email">Email</label>
                <input id="owner_email" type="email" name="owner_email" value="{{ old('owner_email') }}" required autocomplete="username" placeholder="you@business.com">
                @error('owner_email')<div class="hint" style="color:var(--err-fg)">{{ $message }}</div>@enderror
            </div>
            <div class="form-row">
                <div class="field">
                    <label for="owner_password">Password</label>
                    <input id="owner_password" type="password" name="owner_password" required autocomplete="new-password" placeholder="At least 8 characters">
                    @error('owner_password')<div class="hint" style="color:var(--err-fg)">{{ $message }}</div>@enderror
                </div>
                <div class="field">
                    <label for="owner_password_confirmation">Confirm</label>
                    <input id="owner_password_confirmation" type="password" name="owner_password_confirmation" required autocomplete="new-password" placeholder="Repeat password">
                </div>
            </div>
            <button type="submit" class="btn btn-accent btn-block"><x-icon name="sparkle" size="16"/> Create workspace</button>
        </form>
    </div>
    <p class="auth-switch">Already have an account? <a href="{{ route('login') }}">Log in</a></p>
@endsection
