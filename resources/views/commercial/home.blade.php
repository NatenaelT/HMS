@extends('layouts.app')
@section('title', 'Betanor Hospitality — ERP for hotels & restaurants')
@section('layout', 'bare')

@section('content')
@include('commercial.partials.nav')

<section class="cm-wrap">
    <header class="cm-hero">
        <div class="eyebrow">Hospitality ERP</div>
        <h1>{{ $page?->title ?? 'Run your whole hospitality business on Betanor' }}</h1>
        <p class="muted cm-lede">
            {!! $page?->published_body ?? 'Front desk, restaurant POS, kitchen, inventory, finance, CRM and more — one multilingual platform for hotels, restaurants and groups across Ethiopia. Pick a package, pay securely and get your own workspace in minutes.' !!}
        </p>
        <div style="display:flex;gap:12px;justify-content:center;flex-wrap:wrap;margin-top:18px">
            <a class="btn btn-accent" href="{{ route('commercial.pricing') }}">See packages</a>
            <a class="btn btn-ghost" href="{{ route('register') }}">Start free trial</a>
        </div>
    </header>

    @if ($packages->isNotEmpty())
    <section>
        <h2 style="text-align:center">Popular packages</h2>
        <div class="cm-grid">
            @foreach ($packages->take(3) as $pkg)
                <article class="cm-card">
                    <h3 class="cm-card__name">{{ $pkg['name'] }}</h3>
                    @if ($pkg['description'])<p class="muted cm-card__desc">{{ $pkg['description'] }}</p>@endif
                    @php($first = collect($pkg['prices'])->first())
                    @if ($first)
                        <div class="cm-price"><span class="cm-price__amt">{{ number_format($first/100,2) }} {{ $pkg['currency'] }}</span><span class="cm-price__cycle">from</span></div>
                    @endif
                    <div class="cm-chips">
                        @foreach (array_slice($pkg['included_modules'], 0, 5) as $m)<span class="pill">{{ $m['name'] }}</span>@endforeach
                    </div>
                    <a class="btn btn-ghost btn-block" href="{{ route('commercial.pricing') }}">Compare packages</a>
                </article>
            @endforeach
        </div>
    </section>
    @endif

    <section style="margin-top:44px">
        <h2 style="text-align:center">Built for every hospitality business</h2>
        <div class="cm-sections">
            @foreach ($industries as $slug => $name)
                <a class="cm-feature" href="{{ route('commercial.industry', $slug) }}" style="text-decoration:none;color:inherit">
                    <strong>{{ $name }}</strong>
                    <p class="muted small" style="margin:.4em 0 0">Tailored setup &amp; modules →</p>
                </a>
            @endforeach
        </div>
    </section>

    <section class="cm-cta">
        <h2>Ready to get started?</h2>
        <p class="muted">Create your workspace, choose a package and pay securely with Chapa.</p>
        <a class="btn btn-accent" href="{{ route('register') }}">Create your workspace</a>
    </section>
</section>

@include('commercial.partials.footer')
@include('commercial.partials.styles')
@endsection
