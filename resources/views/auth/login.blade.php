@extends('layouts.app')
@section('layout', 'plain')
@section('title', 'Log in · Betanor Hospitality')

@section('content')
    <div class="card" style="max-width:420px; margin:40px auto;">
        <h1>Log in</h1>
        <form method="POST" action="{{ route('login.store') }}">
            @csrf
            <p>
                <label class="muted" for="email">Email</label>
                <input id="email" type="email" name="email" value="{{ old('email') }}" required autofocus>
            </p>
            <p>
                <label class="muted" for="password">Password</label>
                <input id="password" type="password" name="password" required>
            </p>
            <p><label class="muted"><input type="checkbox" name="remember"> Remember me</label></p>
            <button type="submit">Log in</button>
        </form>
    </div>
@endsection
