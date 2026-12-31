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
    <link rel="preload" as="font" type="font/woff2" href="{{ asset('fonts/instrument-sans-latin-400-normal.woff2') }}" crossorigin>
    <link rel="preload" as="font" type="font/woff2" href="{{ asset('fonts/instrument-sans-latin-600-normal.woff2') }}" crossorigin>
    <link rel="stylesheet" href="{{ asset('css/betanor.css') }}?v=8">
    <style>
        :root {
            {{-- cssVariables() are validated/whitelisted (hex colours + known font strings);
                 emit raw so quotes in font-family are not HTML-escaped (which breaks CSS parsing). --}}
            @foreach ($branding->cssVariables() as $k => $v){!! $k !!}: {!! $v !!};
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
                <button class="rail-toggle" data-rail-toggle aria-label="Collapse sidebar" aria-pressed="false" title="Collapse sidebar">⟨</button>
                <div class="topbar__title">@yield('title', $brandName)</div>
                <div class="topbar__spacer"></div>
                @if ($brandPreview ?? false)<span class="badge badge--warn">Theme preview</span>@endif
                @if ($tenant)<span class="pill">{{ strtoupper(app()->getLocale()) }}</span>@endif
                <div class="topbar__actions">
                    {{-- Help is opt-in: hidden until tapped. JS hides this button when a page has no help panel. --}}
                    <button type="button" class="icon-btn" data-help-toggle aria-pressed="false" hidden>
                        <x-icon name="help" size="16"/> <span class="help-toggle__label">Help</span>
                    </button>
                    @auth
                        @php($nUnread = app(\App\Domain\Notifications\NotificationService::class)->unreadCount(auth()->user()))
                        <a class="icon-btn notif-bell" href="{{ route('notifications.index') }}" aria-label="Notifications">
                            <x-icon name="bell" size="16"/>
                            @if ($nUnread)<span class="notif-dot">{{ $nUnread > 9 ? '9+' : $nUnread }}</span>@endif
                        </a>
                        <div class="account" data-account>
                            <button type="button" class="account__btn" data-account-toggle aria-haspopup="true" aria-expanded="false">
                                <span class="account__avatar">{{ mb_strtoupper(mb_substr(auth()->user()->name, 0, 1)) }}</span>
                                <span class="account__name">{{ auth()->user()->name }}</span>
                                <span class="account__caret"><x-icon name="arrow-right" size="14" style="transform:rotate(90deg)"/></span>
                            </button>
                            <div class="account__menu" role="menu">
                                <div class="account__head">
                                    <div class="nm">{{ auth()->user()->name }}</div>
                                    <div class="em">{{ auth()->user()->email }}</div>
                                </div>
                                @if ($tenant)
                                    <a class="account__item" role="menuitem" href="{{ route('home') }}"><x-icon name="overview" size="16"/> Dashboard</a>
                                @endif
                                <form class="account__form" method="POST" action="{{ route('logout') }}">@csrf
                                    <button class="account__item account__item--danger" role="menuitem" type="submit"><x-icon name="logout" size="16"/> Log out</button>
                                </form>
                            </div>
                        </div>
                    @endauth
                </div>
            </header>
            <main class="main">
                @yield('content')
            </main>
        </div>
    </div>
@elseif ($layout === 'site')
    {{-- Premium public marketing site for a tenant's guests --}}
    <div class="site">
        <header class="site__header">
            <div class="site__header-in">
                <a class="site__brand" href="{{ route('home') }}">
                    @if ($branding->logoUrl)
                        <img src="{{ $branding->logoUrl }}" alt="{{ $brandName }}">
                    @else
                        <span class="sidebar__logo-fallback">{{ mb_substr($brandName, 0, 1) }}</span>
                    @endif
                    <span>{{ $brandName }}</span>
                </a>
                <nav class="site__nav" aria-label="Primary">
                    @if ($tenant)<a class="btn btn-accent btn-sm" href="{{ route('public.property') }}">Book a stay</a>@endif
                    @auth
                        <a class="btn btn-ghost btn-sm" href="{{ route('home') }}">Console</a>
                    @else
                        <a class="btn btn-ghost btn-sm" href="{{ route('login') }}">Staff log in</a>
                    @endauth
                </nav>
            </div>
        </header>
        <main class="site__main">
            @yield('content')
        </main>
        <footer class="site__footer">
            <div class="site__footer-in">
                <div style="max-width:320px">
                    <div class="site__brand">{{ $brandName }}</div>
                    <p class="muted" style="color:rgba(255,255,255,.7);margin-top:10px">Always Welcome, Always Ready.</p>
                </div>
                <div class="site__footer-col">
                    <h4>Guests</h4>
                    @if ($tenant)<a href="{{ route('public.property') }}">Book a stay</a>@endif
                    <a href="{{ route('login') }}">Staff log in</a>
                </div>
            </div>
            <div class="site__footer-note">© {{ date('Y') }} {{ $brandName }} · Powered by Betanor Hospitality</div>
        </footer>
    </div>
@elseif ($layout === 'bare')
    {{-- Bare layout: public commercial site supplies its own header/footer. --}}
    <main class="bare">
        @yield('content')
    </main>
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
                <form method="POST" action="{{ route('logout') }}" class="account__form" style="margin-left:14px">@csrf
                    <button type="submit" class="btn-sm" style="background:rgba(255,255,255,.14);color:#fff;border:1px solid rgba(255,255,255,.28)">Log out</button>
                </form>
            @endauth
        </div>
        <main class="plain__main">
            @yield('content')
        </main>
    </div>
@endif

<script src="{{ asset('js/betanor.js') }}?v=8" defer></script>
</body>
</html>
