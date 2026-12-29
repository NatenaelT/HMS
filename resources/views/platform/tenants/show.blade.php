@extends('layouts.app')
@section('title', 'Platform · '.$tenant->name)

@section('content')
    <div class="page-head">
        <div>
            <a class="back-link" href="{{ route('platform.tenants') }}"><x-icon name="arrow-left" size="15"/> Tenants</a>
            <h1>{{ $tenant->name }}</h1>
            <p class="muted">
                <code>{{ $tenant->slug }}.{{ config('betanor.root_domain') }}</code>
                @if ($tenant->status === 'active')
                    · <span class="badge badge--ok"><span class="dot"></span> Active</span>
                @elseif ($tenant->status === 'suspended')
                    · <span class="badge badge--warn"><span class="dot"></span> Suspended</span>
                @else
                    · <span class="badge badge--muted">{{ ucfirst($tenant->status) }}</span>
                @endif
            </p>
        </div>
        <div class="btn-row">
            <a class="btn btn-ghost" href="{{ route('platform.tenants.edit', $tenant) }}"><x-icon name="edit" size="16"/> Edit</a>
            <a class="btn btn-ghost" href="{{ route('platform.branding.edit', $tenant) }}"><x-icon name="branding" size="16"/> Branding</a>
            @if ($tenant->status === 'active')
                <form method="POST" action="{{ route('platform.tenants.suspend', $tenant) }}" class="inline">@csrf
                    <button type="submit" class="btn btn-ghost"><x-icon name="pause" size="15"/> Suspend</button>
                </form>
            @else
                <form method="POST" action="{{ route('platform.tenants.activate', $tenant) }}" class="inline">@csrf
                    <button type="submit" class="btn"><x-icon name="play" size="15"/> Activate</button>
                </form>
            @endif
        </div>
    </div>

    <x-help area="platform.tenant.show" />

    <div class="grid grid--3">
        <div class="stat"><div class="stat__label">Team members</div><div class="stat__value">{{ $tenant->memberships_count }}</div></div>
        <div class="stat"><div class="stat__label">Properties</div><div class="stat__value">{{ $tenant->properties_count }}</div></div>
        <div class="stat"><div class="stat__label">Outlets</div><div class="stat__value">{{ $tenant->outlets_count }}</div></div>
    </div>

    <div class="grid grid--2" style="align-items:start">
        <div class="card stack">
            <h2><x-icon name="tenants" size="18"/> Profile</h2>
            <dl class="deflist">
                <dt>Legal name</dt><dd>{{ $tenant->legal_name ?: '—' }}</dd>
                <dt>Currency</dt><dd>{{ $tenant->currency }}</dd>
                <dt>Default language</dt><dd>{{ strtoupper($tenant->default_locale) }}</dd>
                <dt>Timezone</dt><dd>{{ $tenant->timezone }}</dd>
                <dt>Owner</dt><dd>{{ $owner?->name ?? '—' }} @if($owner)<span class="muted small">· {{ $owner->email }}</span>@endif</dd>
            </dl>
        </div>

        <div class="card stack">
            <h2><x-icon name="plans" size="18"/> Subscription</h2>
            @if ($subscription)
                <p>
                    <strong>{{ $subscription->planVersion->plan->name }}</strong>
                    <span class="muted">v{{ $subscription->planVersion->version }}</span> ·
                    <span class="badge {{ $subscription->isEntitled() ? 'badge--ok' : 'badge--muted' }}">{{ $subscription->state }}</span>
                </p>
                <p class="muted small">
                    {{ number_format($subscription->planVersion->price_minor / 100, 2) }} {{ $subscription->planVersion->currency }}/{{ $subscription->planVersion->billing_period }}
                    @if ($subscription->current_period_end) · renews {{ $subscription->current_period_end->format('M j, Y') }}@endif
                </p>
            @else
                <p class="muted">No active subscription.</p>
            @endif

            <form method="POST" action="{{ route('platform.tenants.subscription', $tenant) }}" class="stack" style="margin-top:8px">@csrf
                <div class="field">
                    <label for="plan_version_id">{{ $subscription ? 'Change plan' : 'Assign a plan' }}</label>
                    <select id="plan_version_id" name="plan_version_id" required>
                        <option value="">Select a plan…</option>
                        @foreach ($plans as $plan)
                            @foreach ($plan->versions as $version)
                                <option value="{{ $version->id }}" @selected($subscription && $subscription->plan_version_id === $version->id)>
                                    {{ $plan->name }} · v{{ $version->version }} · {{ number_format($version->price_minor / 100, 2) }} {{ $version->currency }}
                                </option>
                            @endforeach
                        @endforeach
                    </select>
                </div>
                <div><button type="submit" class="btn"><x-icon name="check" size="15"/> Update subscription</button></div>
            </form>
        </div>
    </div>

    @if ($tenant->status !== 'active')
        <div class="card">
            <h2 style="color:var(--err-fg)"><x-icon name="trash" size="18"/> Danger zone</h2>
            <p class="muted">Permanently delete this tenant and all its data. This cannot be undone.</p>
            <form method="POST" action="{{ route('platform.tenants.destroy', $tenant) }}" class="inline"
                  onsubmit="return confirm('Delete {{ $tenant->name }} and all its data? This cannot be undone.');">
                @csrf @method('DELETE')
                <button type="submit" class="btn btn-danger"><x-icon name="trash" size="15"/> Delete tenant</button>
            </form>
        </div>
    @endif
@endsection
