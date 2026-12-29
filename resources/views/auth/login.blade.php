@extends('layouts.auth')
@section('title', 'Log in · Betanor Hospitality')

@section('aside')
    <ul class="auth-aside__points">
        <li><x-icon name="frontdesk" size="20"/> Front desk, POS &amp; kitchen in one place</li>
        <li><x-icon name="finance" size="20"/> Finance, inventory &amp; HR built in</li>
        <li><x-icon name="shield" size="20"/> Your data stays isolated and secure</li>
    </ul>
@endsection

@section('form')
    <div class="card stack">
        <div>
            <h1 style="margin-bottom:2px">Welcome back</h1>
            <p class="muted">Sign in to your workspace.</p>
        </div>
        <form method="POST" action="{{ route('login.store') }}" class="stack">
            @csrf
            <div class="field">
                <label for="email">Email</label>
                <input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username" placeholder="you@business.com">
            </div>
            <div class="field">
                <label for="password">Password</label>
                <input id="password" type="password" name="password" required autocomplete="current-password" placeholder="••••••••">
            </div>
            <label class="checkbox"><input type="checkbox" name="remember"> Remember me on this device</label>
            <button type="submit" class="btn btn-block"><x-icon name="logout" size="16"/> Log in</button>
        </form>
    </div>
    <p class="auth-switch">New to Betanor? <a href="{{ route('register') }}">Create a workspace</a></p>
@endsection
