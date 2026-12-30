@extends('layouts.app')
@section('title', $industry.' · Betanor Hospitality')
@section('layout', 'bare')

@php($money = fn ($minor, $ccy) => number_format(((int) $minor) / 100, 2).' '.$ccy)

@section('content')
@include('commercial.partials.nav')

<section class="cm-wrap">
    <header class="cm-hero">
        <div class="eyebrow">For {{ $industry }}</div>
        <h1>Betanor Hospitality for {{ $industry }}</h1>
        <p class="muted cm-lede">The modules and capacity that fit {{ strtolower($industry) }} — ready to configure, pay for and launch.</p>
        <div style="margin-top:16px"><a class="btn btn-accent" href="{{ route('register') }}">Start free trial</a></div>
    </header>

    @if ($packages->isNotEmpty())
    <div class="cm-grid">
        @foreach ($packages as $pkg)
            <article class="cm-card">
                <h2 class="cm-card__name">{{ $pkg['name'] }}</h2>
                @php($first = collect($pkg['prices'])->first())
                @if ($first)<div class="cm-price"><span class="cm-price__amt">{{ $money($first, $pkg['currency']) }}</span><span class="cm-price__cycle">from</span></div>@endif
                <div class="cm-chips">
                    @foreach (array_slice($pkg['included_modules'], 0, 6) as $m)<span class="pill">{{ $m['name'] }}</span>@endforeach
                </div>
                <a class="btn btn-ghost btn-block" href="{{ route('commercial.pricing') }}">See full pricing</a>
            </article>
        @endforeach
    </div>
    @else
        <p class="muted">Packages are being finalised for this industry. <a href="{{ route('commercial.page', 'contact') }}">Contact us</a> for a tailored quote.</p>
    @endif

    <section style="margin-top:40px">
        <h2 style="text-align:center">Other hospitality businesses</h2>
        <div class="cm-sections">
            @foreach ($industries as $islug => $iname)
                @continue($islug === $slug)
                <a class="cm-feature" href="{{ route('commercial.industry', $islug) }}" style="text-decoration:none;color:inherit"><strong>{{ $iname }}</strong></a>
            @endforeach
        </div>
    </section>
</section>

@include('commercial.partials.footer')
@include('commercial.partials.styles')
@endsection
