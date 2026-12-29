<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Betanor Hospitality')</title>
    <style>
        :root { --navy:#0f1f3d; --ink:#1a2436; --line:#e3e7ee; --muted:#5b6b85; --bg:#f6f8fb; }
        * { box-sizing: border-box; }
        body { margin:0; font-family: system-ui, "Noto Sans Ethiopic", sans-serif; background:var(--bg); color:var(--ink); }
        header { background:var(--navy); color:#fff; padding:14px 20px; display:flex; justify-content:space-between; align-items:center; }
        header a { color:#cdd7ea; text-decoration:none; margin-left:16px; font-size:14px; }
        header .brand { font-weight:700; letter-spacing:.3px; }
        main { max-width:960px; margin:28px auto; padding:0 20px; }
        .card { background:#fff; border:1px solid var(--line); border-radius:12px; padding:20px; margin-bottom:18px; }
        h1 { font-size:22px; margin:0 0 6px; }
        h2 { font-size:16px; margin:0 0 12px; }
        .muted { color:var(--muted); font-size:14px; }
        table { width:100%; border-collapse:collapse; font-size:14px; }
        th, td { text-align:left; padding:8px 10px; border-bottom:1px solid var(--line); vertical-align:top; }
        th { color:var(--muted); font-weight:600; }
        input[type=text], input[type=email], input[type=password], select { width:100%; padding:8px 10px; border:1px solid var(--line); border-radius:8px; font:inherit; }
        button, .btn { background:var(--navy); color:#fff; border:0; border-radius:8px; padding:8px 14px; font:inherit; cursor:pointer; }
        .btn-ghost { background:#eef2f8; color:var(--navy); }
        .status { background:#e7f6ec; color:#1b6b3a; padding:10px 14px; border-radius:8px; margin-bottom:14px; font-size:14px; }
        .error { background:#fdecec; color:#9b2222; padding:10px 14px; border-radius:8px; margin-bottom:14px; font-size:14px; }
        .pill { display:inline-block; padding:2px 8px; border-radius:999px; font-size:12px; background:#eef2f8; color:var(--navy); }
        form.inline { display:inline; }
    </style>
</head>
<body>
<header>
    <div class="brand">Betanor Hospitality</div>
    <nav>
        <a href="{{ route('home') }}">Home</a>
        @auth
            <a href="{{ route('frontdesk.index') }}">Front desk</a>
            <a href="{{ route('pos.index') }}">POS</a>
            <a href="{{ route('kds.board') }}">KDS</a>
            <a href="{{ route('inventory.index') }}">Inventory</a>
            <a href="{{ route('finance.index') }}">Finance</a>
            <a href="{{ route('crm.index') }}">CRM</a>
            <a href="{{ route('hr.index') }}">HR</a>
            <a href="{{ route('cms.index') }}">Website</a>
            <a href="{{ route('translations.index') }}">Translations</a>
            <form class="inline" method="POST" action="{{ route('logout') }}">@csrf
                <button class="btn-ghost" type="submit">Log out</button>
            </form>
        @else
            <a href="{{ route('login') }}">Log in</a>
        @endauth
    </nav>
</header>
<main>
    @if (session('status'))<div class="status">{{ session('status') }}</div>@endif
    @if ($errors->any())<div class="error">{{ $errors->first() }}</div>@endif
    @yield('content')
</main>
</body>
</html>
