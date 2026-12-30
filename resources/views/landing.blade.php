@extends('layouts.app')
@section('title', $tenant?->name ?? 'Betanor Hospitality')

{{-- Layout: signed-in users get the console dashboard; guests on a tenant host
     get a premium public site; guests on the platform host get a sign-in page. --}}
@if (auth()->check())
    @section('layout', 'app')
@elseif ($tenant)
    @section('layout', 'site')
@else
    @section('layout', 'plain')
@endif

@section('content')
@if (auth()->check())
    @php $user = auth()->user(); @endphp
    {{-- ---------------- Signed-in dashboard ---------------- --}}
    <div class="dash-head">
        <div class="eyebrow"><x-icon name="sparkle" size="14"/> {{ $tenant ? 'Workspace overview' : 'Platform overview' }}</div>
        <h1>@if ($tenant)@t('home.welcome')@else Welcome back, {{ $user->name }} @endif</h1>
        <p class="muted">
            @if ($tenant)
                {{ $tenant->name }} · <span class="pill">{{ strtoupper(app()->getLocale()) }}</span> · Signed in as {{ $user->name }}
            @else
                Platform &amp; billing control plane · Signed in as {{ $user->name }}
            @endif
        </p>
    </div>

    @if (!empty($dashboard['stats']))
        <div class="dash-tiles">
            @foreach ($dashboard['stats'] as $stat)
                <div class="tile">
                    <div class="tile__top">
                        <span class="tile__label">{{ $stat['label'] }}</span>
                        <span class="tile__ic"><x-icon name="{{ $stat['icon'] }}" size="18"/></span>
                    </div>
                    <div class="tile__value">{{ $stat['value'] }}</div>
                    <div class="tile__meta">{{ $stat['meta'] }}</div>
                </div>
            @endforeach
        </div>
    @endif

    @php
        $access = app(\App\Domain\Access\AccessManager::class);
        $can = fn (string $perm) => $tenant && $access->tenantAllows($user, $tenant, $perm);
        $canPlatform = fn (string $perm) => $access->platformAllows($user, $perm);
        $quick = [];
        if ($tenant) {
            if ($can('pms.frontdesk.operate') || $can('pms.reservations.view')) $quick[] = ['frontdesk','Front desk','Arrivals, stays & folios',route('frontdesk.index')];
            if ($can('pos.operate')) $quick[] = ['pos','POS','Take orders & payments',route('pos.index')];
            if ($can('kds.operate')) $quick[] = ['kds','Kitchen display','Live kitchen tickets',route('kds.board')];
            if ($can('inventory.view')) $quick[] = ['inventory','Inventory','Stock & purchasing',route('inventory.index')];
            if ($can('finance.view') || $can('finance.reports.view')) $quick[] = ['finance','Finance','Revenue & control',route('finance.index')];
            if ($can('crm.customers.view')) $quick[] = ['crm','CRM & events','Guests & loyalty',route('crm.index')];
            if ($can('hr.view')) $quick[] = ['hr','HR & payroll','Team & pay runs',route('hr.index')];
            if ($can('billing.view')) $quick[] = ['billing','Subscription','Plan & billing',route('billing.index')];
            if ($can('web.cms.manage')) $quick[] = ['website','Website','Your public pages',route('cms.index')];
            if ($can('branding.manage')) $quick[] = ['branding','Theme & branding','Colours & logo',route('branding.index')];
        } else {
            if ($canPlatform('platform.tenants.view')) $quick[] = ['tenants','Tenants','Manage businesses',route('platform.tenants')];
            $quick[] = ['plans','Plans & pricing','Catalogue',route('platform.plans')];
            if ($canPlatform('platform.health.view')) $quick[] = ['health','Health','System status',route('platform.health')];
            if ($canPlatform('platform.domains.manage')) $quick[] = ['domains','Domains','Custom hostnames',route('platform.domains')];
        }
    @endphp

    @if (!empty($quick))
        <div class="eyebrow" style="margin-top:4px"><x-icon name="arrow-right" size="14"/> Jump back in</div>
        <div class="quick-grid">
            @foreach ($quick as [$icon, $title, $desc, $url])
                <a class="quick" href="{{ $url }}">
                    <span class="chip-ic"><x-icon name="{{ $icon }}" size="20"/></span>
                    <span>
                        <span class="quick__t">{{ $title }}</span>
                        <span class="quick__d">{{ $desc }}</span>
                    </span>
                    <span class="quick__arrow"><x-icon name="arrow-right" size="18"/></span>
                </a>
            @endforeach
        </div>
    @endif

    @if ($tenant)
        <div class="card" style="margin-top:24px;max-width:420px">
            <h2>@t('home.language')</h2>
            <form method="POST" action="{{ route('locale.set') }}" style="display:flex; gap:10px;">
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

@elseif ($tenant)
    {{-- ---------------- Public tenant welcome (guests) ---------------- --}}
    <section class="hero">
        <div class="hero__in">
            <div>
                <span class="hero__badge"><x-icon name="sparkle" size="13"/> {{ $tenant->name }}</span>
                <h1>@t('home.welcome')</h1>
                <p class="hero__lede">A warm stay and attentive service, booked in minutes — no account needed. Secure confirmation, local payment, real people ready to help.</p>
                <div class="hero__cta">
                    <a class="btn btn-accent" href="{{ route('public.property') }}"><x-icon name="frontdesk" size="18"/> Book a stay</a>
                    <a class="btn btn-on-dark" href="{{ route('login') }}">Staff log in</a>
                </div>
                <div class="hero__motto">Always Welcome, Always Ready.</div>
            </div>
            <aside class="hero__card">
                <h2>Why book direct</h2>
                <ul class="hero__facts">
                    <li><span class="chip-ic"><x-icon name="check" size="18"/></span> <span>Instant, secure booking confirmation</span></li>
                    <li><span class="chip-ic"><x-icon name="billing" size="18"/></span> <span>Pay locally in {{ $tenant->currency }}</span></li>
                    <li><span class="chip-ic"><x-icon name="shield" size="18"/></span> <span>Your details stay private and protected</span></li>
                </ul>
            </aside>
        </div>
    </section>

    <section class="section">
        <div class="section__head">
            <div class="eyebrow"><x-icon name="sparkle" size="14"/> What to expect</div>
            <h2>Everything for a comfortable stay</h2>
            <p>From the moment you arrive to the day you leave, {{ $tenant->name }} is set up to make things easy.</p>
        </div>
        <div class="feature-grid">
            <div class="feature">
                <span class="chip-ic chip-ic--navy"><x-icon name="frontdesk" size="20"/></span>
                <h3>Easy booking</h3>
                <p>Check availability and reserve your room in a few taps, with an instant confirmation code.</p>
            </div>
            <div class="feature">
                <span class="chip-ic chip-ic--gold"><x-icon name="pos" size="20"/></span>
                <h3>Dining &amp; service</h3>
                <p>Enjoy on-site dining and services, handled smoothly by a team built around hospitality.</p>
            </div>
            <div class="feature">
                <span class="chip-ic chip-ic--blue"><x-icon name="shield" size="20"/></span>
                <h3>Safe &amp; private</h3>
                <p>Your booking and personal information are protected end to end — isolated and secure.</p>
            </div>
        </div>
    </section>

    <div class="cta-band">
        <div>
            <h2>Ready when you are</h2>
            <p>Reserve your stay at {{ $tenant->name }} today.</p>
        </div>
        <a class="btn btn-accent" href="{{ route('public.property') }}"><x-icon name="arrow-right" size="18"/> Book a stay</a>
    </div>

@else
    {{-- ---------------- Platform / billing host (guest) ---------------- --}}
    <div class="auth-card" style="margin:48px auto">
        <div class="card card--hero">
            <div class="eyebrow"><x-icon name="shield" size="14"/> Betanor Hospitality</div>
            <h1>Platform &amp; billing</h1>
            <p class="muted">This is the Betanor control plane. Sign in to manage tenants, plans and billing.</p>
            <div class="btn-row" style="margin-top:16px">
                <a class="btn" href="{{ route('login') }}"><x-icon name="logout" size="18"/> Log in</a>
                <a class="btn btn-ghost" href="{{ route('register') }}">Create a workspace</a>
            </div>
            <p class="hero__motto" style="color:var(--brand-accent);margin-top:18px">Always Welcome, Always Ready.</p>
        </div>
    </div>
@endif
@endsection
