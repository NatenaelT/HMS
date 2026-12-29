@extends('layouts.app')
@section('title', 'Betanor Hospitality')

@section('content')
    <div class="card">
        @if ($tenant)
            <h1>@t('home.welcome')</h1>
            <p class="muted">{{ $tenant->name }} · <span class="pill">{{ strtoupper(app()->getLocale()) }}</span></p>
            @auth
                <p>@t('home.signed_in_as') {{ auth()->user()->name }}</p>
            @else
                <p class="muted">@t('home.please_sign_in') <a href="{{ route('login') }}">@t('nav.login')</a></p>
            @endauth
        @else
            <h1>Betanor Hospitality — Platform</h1>
            <p class="muted">Platform / billing context. No tenant is bound to this host.</p>
            @auth
                <p>@t('home.signed_in_as') {{ auth()->user()->name }}</p>
            @else
                <p class="muted">@t('home.please_sign_in') <a href="{{ route('login') }}">@t('nav.login')</a></p>
            @endauth
        @endif
    </div>

    @auth
        @if ($tenant)
            <div class="card">
                <h2>@t('home.language')</h2>
                <form method="POST" action="{{ route('locale.set') }}" style="display:flex; gap:10px; max-width:320px;">
                    @csrf
                    <select name="locale">
                        @foreach (app(\App\Domain\Localization\LocaleResolver::class)->tenantLocales($tenant) as $loc)
                            <option value="{{ $loc }}" @selected(app()->getLocale() === $loc)>{{ strtoupper($loc) }}</option>
                        @endforeach
                    </select>
                    <button type="submit">@t('actions.save')</button>
                </form>
            </div>
        @endif
    @endauth
@endsection
