{{--
    Shared error-page shell. Kept deliberately self-contained and defensive:
    error pages must render even when tenant resolution, the database or the
    compiled stylesheet are unavailable, so branding is resolved with a safe
    fallback and critical styles are inlined. Fully responsive (320px → large
    monitors), mobile-first.
--}}
@php
    try {
        $branding = \App\Domain\Branding\TenantBranding::default();
        $primary = $branding->primary ?? '#12356b';
        $accent = method_exists($branding, 'accent') ? ($branding->accent ?? '#d8a33a') : '#d8a33a';
    } catch (\Throwable $e) {
        $primary = '#12356b';
        $accent = '#d8a33a';
    }
    $code = $code ?? ($exception?->getStatusCode() ?? 500);
    $title = $title ?? 'Something went wrong';
    $message = $message ?? 'An unexpected error occurred.';
    $homeUrl = \Illuminate\Support\Facades\Route::has('home') ? route('home') : url('/');
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex">
    <meta name="theme-color" content="{{ $primary }}">
    <title>{{ $code }} · {{ $title }} — Betanor Hospitality</title>
    <link rel="stylesheet" href="{{ asset('css/betanor.css') }}?v=5">
    <style>
        /* Inlined fallback so the page is never unstyled, even if betanor.css fails. */
        :root { --err-primary: {{ $primary }}; --err-accent: {{ $accent }}; }
        .errpage {
            min-height: 100vh; min-height: 100dvh; margin: 0;
            display: flex; align-items: center; justify-content: center;
            padding: clamp(20px, 5vw, 48px);
            background:
                radial-gradient(900px 500px at 90% -10%, color-mix(in srgb, var(--err-accent) 24%, transparent), transparent),
                radial-gradient(800px 600px at -5% 110%, color-mix(in srgb, var(--err-primary) 36%, transparent), transparent),
                linear-gradient(155deg, var(--err-primary), #0e2a56);
            color: #fff; box-sizing: border-box;
            font-family: 'Instrument Sans', 'Noto Sans Ethiopic', ui-sans-serif, system-ui, sans-serif;
        }
        .errpage * { box-sizing: border-box; }
        .errpage__card {
            width: 100%; max-width: 560px; text-align: center;
            background: rgba(255,255,255,.06); border: 1px solid rgba(255,255,255,.16);
            border-radius: 20px; padding: clamp(24px, 6vw, 48px);
            backdrop-filter: blur(6px); -webkit-backdrop-filter: blur(6px);
        }
        .errpage__code {
            font-size: clamp(64px, 20vw, 120px); font-weight: 800; line-height: 1;
            letter-spacing: -0.04em; margin: 0;
            background: linear-gradient(180deg, #fff, var(--err-accent));
            -webkit-background-clip: text; background-clip: text; color: transparent;
        }
        .errpage__title { font-size: clamp(20px, 5vw, 28px); font-weight: 700; margin: 8px 0 10px; color: #fff; }
        .errpage__msg { font-size: clamp(14px, 3.6vw, 16px); line-height: 1.6; color: rgba(255,255,255,.85); margin: 0 auto 28px; max-width: 42ch; }
        .errpage__actions { display: flex; flex-wrap: wrap; gap: 12px; justify-content: center; }
        .errpage__btn {
            display: inline-flex; align-items: center; justify-content: center; gap: 8px;
            min-height: 46px; padding: 0 20px; border-radius: 12px; font-weight: 600; font-size: 15px;
            text-decoration: none; cursor: pointer; border: 1px solid transparent; width: 100%;
        }
        @media (min-width: 420px) { .errpage__btn { width: auto; } }
        .errpage__btn--primary { background: var(--err-accent); color: #17243a; }
        .errpage__btn--ghost { background: rgba(255,255,255,.1); color: #fff; border-color: rgba(255,255,255,.3); }
        .errpage__btn:hover { filter: brightness(1.06); }
        .errpage__brand { margin-top: 28px; font-size: 13px; color: rgba(255,255,255,.55); }
        .errpage__ref { margin-top: 10px; font-size: 12px; color: rgba(255,255,255,.4); word-break: break-all; }
    </style>
</head>
<body>
    <main class="errpage" role="main">
        <div class="errpage__card">
            <p class="errpage__code">{{ $code }}</p>
            <h1 class="errpage__title">{{ $title }}</h1>
            <p class="errpage__msg">{{ $message }}</p>
            <div class="errpage__actions">
                <a class="errpage__btn errpage__btn--primary" href="{{ $homeUrl }}">Go to dashboard</a>
                <a class="errpage__btn errpage__btn--ghost" href="javascript:history.length>1?history.back():location.assign('{{ $homeUrl }}')">Go back</a>
            </div>
            <p class="errpage__brand">Betanor Hospitality</p>
            @isset($reference)
                <p class="errpage__ref">Reference: {{ $reference }}</p>
            @endisset
        </div>
    </main>
</body>
</html>
