@extends('layouts.app')
@section('title', 'Platform · '.$plan->name)

@section('content')
    <div class="page-head">
        <div>
            <a class="back-link" href="{{ route('platform.packages') }}"><x-icon name="arrow-left" size="15"/> Packages</a>
            <h1>{{ $plan->name }} <code class="muted">{{ $plan->key }}</code></h1>
            @if ($plan->description)<p class="muted">{{ $plan->description }}</p>@endif
        </div>
        <span class="badge {{ $plan->is_active ? 'badge--ok' : 'badge--muted' }}">{{ $plan->is_active ? 'Active' : 'Inactive' }}</span>
    </div>

    @if ($canManage)
        <div class="card">
            <div class="btn-row">
                <form method="POST" action="{{ route('platform.packages.new-version', $plan) }}">@csrf<button class="btn btn-accent btn-sm" type="submit"><x-icon name="plus" size="14"/> New draft version</button></form>
                <form method="POST" action="{{ route('platform.packages.duplicate', $plan) }}">@csrf<button class="btn btn-ghost btn-sm" type="submit"><x-icon name="plans" size="14"/> Duplicate</button></form>
                @if ($plan->is_active)
                    <form method="POST" action="{{ route('platform.packages.deactivate', $plan) }}">@csrf<button class="btn btn-ghost btn-sm" type="submit"><x-icon name="pause" size="14"/> Deactivate</button></form>
                @else
                    <form method="POST" action="{{ route('platform.packages.activate', $plan) }}">@csrf<button class="btn btn-ghost btn-sm" type="submit"><x-icon name="play" size="14"/> Activate</button></form>
                @endif
            </div>
        </div>
    @endif

    @php $types = collect($plan->target_business_types ?? [])->map(fn ($t) => $businessTypes[$t] ?? $t); @endphp
    @if ($types->isNotEmpty())
        <div class="card"><span class="muted small">Target business types:</span> {{ $types->join(', ') }}</div>
    @endif

    @foreach ($plan->versions as $version)
        <div class="card stack">
            <div class="row between">
                <h2>Version {{ $version->version }}</h2>
                <span class="badge {{ $version->state === 'published' ? 'badge--ok' : ($version->state === 'draft' ? 'badge--warn' : 'badge--muted') }}">{{ ucfirst($version->state) }}</span>
            </div>

            <div class="grid grid--2">
                <div>
                    <table>
                        <tbody>
                        <tr><td class="muted">Monthly</td><td class="mono">{{ number_format($version->price_minor / 100, 2) }} {{ $version->currency }}</td></tr>
                        @if ($version->quarterly_price_minor !== null)<tr><td class="muted">Quarterly</td><td class="mono">{{ number_format($version->quarterly_price_minor / 100, 2) }} {{ $version->currency }}</td></tr>@endif
                        @if ($version->annual_price_minor !== null)<tr><td class="muted">Annual</td><td class="mono">{{ number_format($version->annual_price_minor / 100, 2) }} {{ $version->currency }}</td></tr>@endif
                        <tr><td class="muted">Setup fee</td><td class="mono">{{ number_format(($version->setup_fee_minor ?? 0) / 100, 2) }} {{ $version->currency }}</td></tr>
                        <tr><td class="muted">Trial / grace</td><td>{{ $version->trial_days }}d / {{ $version->grace_days }}d</td></tr>
                        <tr><td class="muted">Premium support</td><td>{{ $version->premium_support ? 'Yes' : 'No' }}</td></tr>
                        <tr><td class="muted">Subscribers</td><td>{{ $subscriberCounts[$version->id] ?? 0 }}</td></tr>
                        </tbody>
                    </table>
                </div>
                <div>
                    <p class="muted small">Included modules</p>
                    <p>@forelse ($version->features->where('pivot.is_optional', false) as $f)<span class="badge badge--ok">{{ $f->key }}</span> @empty <span class="muted">—</span> @endforelse</p>
                    <p class="muted small">Optional modules</p>
                    <p>@forelse ($version->features->where('pivot.is_optional', true) as $f)<span class="badge badge--info">{{ $f->key }}</span> @empty <span class="muted">—</span> @endforelse</p>
                    <p class="muted small">Capacity limits</p>
                    <p>@forelse ($version->limits as $l)<span class="badge badge--muted">{{ $l->meter?->key }}: {{ $l->hard_limit ?? '∞' }}</span> @empty <span class="muted">—</span> @endforelse</p>
                </div>
            </div>

            @if ($canManage && $version->state === 'draft')
                <div class="btn-row">
                    <a class="btn btn-ghost btn-sm" href="{{ route('platform.packages.version.edit', [$plan, $version]) }}"><x-icon name="edit" size="14"/> Edit</a>
                    <form method="POST" action="{{ route('platform.packages.version.publish', [$plan, $version]) }}">@csrf<button class="btn btn-accent btn-sm" type="submit"><x-icon name="check" size="14"/> Publish</button></form>
                </div>
            @endif
        </div>
    @endforeach
@endsection
