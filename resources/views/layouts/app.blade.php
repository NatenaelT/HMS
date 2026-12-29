@php
    /** @var \App\Domain\Branding\TenantBranding $branding */
    $branding = $branding ?? \App\Domain\Branding\TenantBranding::default();
    $tenant = app(\App\Support\Tenancy\TenantContext::class)->tenant();
    $layout = trim($__env->yieldContent('layout', auth()->check() ? 'app' : 'plain'));
    $brandName = $tenant?->name ?? 'Betanor Hospitality';
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="{{ $branding->primary }}">
    <title>@yield('title', 'Betanor Hospitality')</title>
    <link rel="stylesheet" href="{{ asset('css/betanor.css') }}?v=1">
    <style>
        :root {
            @foreach ($branding->cssVariables() as $k => $v){{ $k }}: {{ $v }};
            @endforeach
        }
    </style>
</head>
<body @if(app()->getLocale() === 'am') lang="am" @endif>

@if (session('status') || $errors->any())
    <div class="toast-stack">
        @if (session('status'))<div class="toast" data-auto>{{ session('status') }}</div>@endif
        @foreach ($errors->all() as $error)<div class="toast" data-auto>{{ $error }}</div>@endforeach
    </div>
@endif

@if ($layout === 'app')
    {{-- Management console shell: collapsible sidebar + topbar --}}
    <div class="shell">
        <div class="scrim" data-scrim></div>
        <aside class="sidebar" data-sidebar>
            <div class="sidebar__brand">
                @if ($branding->logoUrl)
                    <img src="{{ $branding->logoUrl }}" alt="{{ $brandName }}">
                @else
                    <span class="sidebar__logo-fallback">{{ mb_substr($brandName, 0, 1) }}</span>
                    <span>{{ $brandName }}</span>
                @endif
            </div>
            <nav class="sidebar__nav" aria-label="Main">
                @include('layouts.partials.nav')
            </nav>
            @auth
                <div class="sidebar__foot">
                    <div class="muted" style="color:inherit;opacity:.8">{{ auth()->user()->name }}</div>
                    <form method="POST" action="{{ route('logout') }}" style="margin-top:8px">@csrf
                        <button class="btn-ghost btn-sm btn-block" type="submit">Log out</button>
                    </form>
                </div>
            @endauth
        </aside>

        <div class="content">
            <header class="topbar">
                <button class="menu-toggle" data-menu-toggle aria-label="Toggle menu" aria-expanded="false">☰</button>
                <div class="topbar__title">@yield('title', $brandName)</div>
                <div class="topbar__spacer"></div>
                @if ($brandPreview ?? false)<span class="badge badge--warn">Theme preview</span>@endif
                @if ($tenant)<span class="pill">{{ strtoupper(app()->getLocale()) }}</span>@endif
            </header>
            <main class="main">
                @yield('content')
            </main>
        </div>
    </div>
@else
    {{-- Plain layout: public guest pages, auth, landing --}}
    <div class="plain">
        <div class="plain__bar">
            @if ($branding->logoUrl)
                <img src="{{ $branding->logoUrl }}" alt="{{ $brandName }}">
            @else
                <span class="sidebar__logo-fallback">{{ mb_substr($brandName, 0, 1) }}</span>
            @endif
            <span>{{ $brandName }}</span>
            <span style="flex:1"></span>
            @auth
                <a href="{{ route('home') }}" style="color:inherit">Console</a>
            @endauth
        </div>
        <main class="plain__main">
            @yield('content')
        </main>
    </div>
@endif

<script src="{{ asset('js/betanor.js') }}?v=1" defer></script>
</body>
</html>
