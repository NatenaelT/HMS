@php
    $branding = $branding ?? \App\Domain\Branding\TenantBranding::default();
    $tenant = app(\App\Support\Tenancy\TenantContext::class)->tenant();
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
    <link rel="stylesheet" href="{{ asset('css/betanor.css') }}?v=3">
    <style>
        :root {
            {{-- Validated/whitelisted values; emit raw so font-family quotes aren't HTML-escaped. --}}
            @foreach ($branding->cssVariables() as $k => $v){!! $k !!}: {!! $v !!};
            @endforeach
        }
    </style>
</head>
<body>

@if (session('status') || $errors->any())
    <div class="toast-stack">
        @if (session('status'))<div class="toast" data-auto>{{ session('status') }}</div>@endif
        @foreach ($errors->all() as $error)<div class="toast" data-auto>{{ $error }}</div>@endforeach
    </div>
@endif

<div class="auth-wrap">
    <aside class="auth-aside">
        <div class="auth-aside__brand">
            @if ($branding->logoUrl)
                <img src="{{ $branding->logoUrl }}" alt="{{ $brandName }}" style="max-height:40px">
            @else
                <span class="sidebar__logo-fallback">{{ mb_substr($brandName, 0, 1) }}</span>
            @endif
            <span>{{ $brandName }}</span>
        </div>
        <div>
            <h1>Run your hospitality business, end to end.</h1>
            @yield('aside')
        </div>
        <p class="muted" style="color:rgba(255,255,255,.65)">© {{ date('Y') }} Betanor Hospitality</p>
    </aside>

    <main class="auth-main">
        <div class="auth-card">
            @yield('form')
        </div>
    </main>
</div>

<script src="{{ asset('js/betanor.js') }}?v=3" defer></script>
</body>
</html>
