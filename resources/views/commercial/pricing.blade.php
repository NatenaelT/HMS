@extends('layouts.app')
@section('title', 'Pricing · Betanor Hospitality')
@section('layout', 'bare')

@php
    $cycleLabels = ['monthly' => 'per month', 'quarterly' => 'per quarter', 'annual' => 'per year'];
    $money = fn ($minor, $ccy) => number_format(((int) $minor) / 100, 2).' '.$ccy;
@endphp

@section('content')
@include('commercial.partials.nav')

<section class="cm-wrap">
    <header class="cm-hero">
        <div class="eyebrow">Subscription packages</div>
        <h1>{{ $page?->title ?? 'Simple, transparent pricing' }}</h1>
        <p class="muted cm-lede">
            {!! $page?->published_body ?? 'Choose the package that fits your business. Prices are in ETB and configured by Betanor — switch or upgrade at any time.' !!}
        </p>
    </header>

    @if ($packages->isEmpty())
        <p class="muted">Packages are being finalised. Please check back shortly or <a href="{{ route('commercial.page', 'contact') }}">contact us</a>.</p>
    @else
    <div class="cm-grid" role="list">
        @foreach ($packages as $pkg)
            <article class="cm-card" role="listitem">
                <h2 class="cm-card__name">{{ $pkg['name'] }}</h2>
                @if ($pkg['description'])<p class="muted cm-card__desc">{{ $pkg['description'] }}</p>@endif

                <div class="cm-prices">
                    @foreach ($pkg['prices'] as $cycle => $minor)
                        <div class="cm-price">
                            <span class="cm-price__amt">{{ $money($minor, $pkg['currency']) }}</span>
                            <span class="cm-price__cycle">{{ $cycleLabels[$cycle] ?? $cycle }}</span>
                        </div>
                    @endforeach
                    @if (empty($pkg['prices']))<div class="muted">Contact us for pricing</div>@endif
                </div>

                <ul class="cm-facts">
                    @if ($pkg['setup_fee_minor'] > 0)<li>Setup fee: {{ $money($pkg['setup_fee_minor'], $pkg['currency']) }}</li>@endif
                    @if ($pkg['trial_days'] > 0)<li>{{ $pkg['trial_days'] }}-day free trial</li>@endif
                    <li>{{ $pkg['support_level'] }} support</li>
                    @foreach ($pkg['capacities'] as $cap)
                        <li>{{ $cap['name'] }}: {{ $cap['hard'] ?? $cap['soft'] ?? 'Unlimited' }}</li>
                    @endforeach
                </ul>

                @if (! empty($pkg['included_modules']))
                    <div class="cm-mods">
                        <div class="cm-mods__h">Included modules</div>
                        <div class="cm-chips">
                            @foreach ($pkg['included_modules'] as $m)<span class="pill">{{ $m['name'] }}</span>@endforeach
                        </div>
                    </div>
                @endif
                @if (! empty($pkg['optional_modules']))
                    <div class="cm-mods">
                        <div class="cm-mods__h">Optional add-on modules</div>
                        <div class="cm-chips">
                            @foreach ($pkg['optional_modules'] as $m)<span class="pill pill--ghost">{{ $m['name'] }}</span>@endforeach
                        </div>
                    </div>
                @endif

                <a class="btn btn-accent btn-block" href="{{ route('register') }}">
                    {{ $pkg['trial_days'] > 0 ? 'Start free trial' : 'Get started' }}
                </a>
            </article>
        @endforeach
    </div>

    {{-- Comparison matrix --}}
    @if (! empty($comparison['modules']))
    <section class="cm-compare">
        <h2>Compare modules</h2>
        <div class="cm-table-scroll">
            <table class="cm-table">
                <thead>
                    <tr>
                        <th scope="col">Module</th>
                        @foreach ($packages as $pkg)<th scope="col">{{ $pkg['name'] }}</th>@endforeach
                    </tr>
                </thead>
                <tbody>
                    @foreach ($comparison['modules'] as $mod)
                        <tr>
                            <th scope="row">{{ $mod['name'] }}</th>
                            @foreach ($packages as $pkg)
                                <td class="cm-cell">{!! ($comparison['matrix'][$mod['key']][$pkg['key']] ?? false) ? '<span class="cm-yes" aria-label="Included">✓</span>' : '<span class="cm-no" aria-label="Not included">—</span>' !!}</td>
                            @endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>
    @endif

    @if ($addons->isNotEmpty())
    <section class="cm-addons">
        <h2>Optional add-ons</h2>
        <div class="cm-grid cm-grid--sm">
            @foreach ($addons as $addon)
                <div class="cm-addon">
                    <div class="cm-addon__name">{{ $addon->name }}</div>
                    @if ($addon->description)<p class="muted small">{{ $addon->description }}</p>@endif
                    <div class="cm-addon__price">{{ $money($addon->price_minor, $addon->currency) }}@if($addon->billing_frequency) <span class="muted small">/ {{ $addon->billing_frequency }}</span>@endif</div>
                </div>
            @endforeach
        </div>
    </section>
    @endif
    @endif

    <section class="cm-cta">
        <h2>Need something tailored?</h2>
        <p class="muted">Hotel groups and enterprise deployments can request a custom quotation with negotiated capacity and SLAs.</p>
        <a class="btn btn-ghost" href="{{ route('commercial.page', 'contact') }}">Request an enterprise quote</a>
    </section>
</section>

@include('commercial.partials.footer')
@include('commercial.partials.styles')
@endsection
