@extends('layouts.app')
@section('title', 'Subscription & billing')

@section('content')
    <div class="page-head">
        <div>
            <h1>Subscription</h1>
            <p class="muted">Your plan, billing and payment history.</p>
        </div>
    </div>

    <x-help area="billing" />

    <div class="card card--hero stack">
        <h2><x-icon name="plans" size="18"/> Current plan</h2>
        @if ($subscription && $subscription->planVersion)
            <div class="row between" style="align-items:flex-start">
                <div>
                    <div style="font-size:22px;font-weight:700">{{ $subscription->planVersion->plan->name }}
                        <span class="muted" style="font-size:15px">v{{ $subscription->planVersion->version }}</span></div>
                    <p class="muted" style="margin:4px 0 0">
                        {{ number_format($subscription->planVersion->price_minor / 100, 2) }} {{ $subscription->planVersion->currency }}
                        / {{ $subscription->planVersion->billing_period }}
                        @if ($subscription->current_period_end) · renews {{ $subscription->current_period_end->format('M j, Y') }}@endif
                    </p>
                </div>
                <span class="badge {{ $subscription->isEntitled() ? 'badge--ok' : 'badge--warn' }}"><span class="dot"></span> {{ ucfirst($subscription->state) }}</span>
            </div>
        @else
            <p class="muted">You don't have an active subscription yet. Choose a plan below to get started.</p>
        @endif
    </div>

    @if ($canManage)
        <h2 style="margin:var(--space-5) 0 var(--space-3)">{{ $subscription ? 'Change your plan' : 'Choose a plan' }}</h2>
        @if ($plans->isEmpty())
            <div class="card"><p class="muted">No plans are available right now. Please contact support.</p></div>
        @else
            <div class="grid grid--auto">
                @foreach ($plans as $plan)
                    @php($version = $plan->versions->last())
                    @php($isCurrent = $subscription && $subscription->plan_version_id === $version->id)
                    <div class="card stack {{ $isCurrent ? 'plan-card--current' : '' }}" style="margin:0">
                        <div class="row between">
                            <h3 style="margin:0">{{ $plan->name }}</h3>
                            @if ($isCurrent)<span class="badge badge--ok">Current</span>@endif
                        </div>
                        <div style="font-size:24px;font-weight:750;letter-spacing:-.02em">
                            {{ number_format($version->price_minor / 100, 2) }}
                            <span class="muted" style="font-size:14px;font-weight:600">{{ $version->currency }}/{{ $version->billing_period }}</span>
                        </div>
                        @if ($version->trial_days)<p class="muted small" style="margin:0">{{ $version->trial_days }}-day free trial</p>@endif
                        <form method="POST" action="{{ route('billing.checkout') }}" style="margin-top:auto">@csrf
                            <input type="hidden" name="plan_version_id" value="{{ $version->id }}">
                            <button type="submit" class="btn {{ $isCurrent ? 'btn-ghost' : 'btn-accent' }} btn-block" {{ $isCurrent ? 'disabled' : '' }}>
                                @if ($isCurrent) Current plan @else <x-icon name="arrow-right" size="15"/> Choose {{ $plan->name }} @endif
                            </button>
                        </form>
                    </div>
                @endforeach
            </div>
        @endif
    @endif

    {{-- What your plan includes (brief §25) --}}
    @if ($subscription)
        <div class="grid grid--2" style="margin-top:var(--space-5)">
            <div class="card stack">
                <h2><x-icon name="registry" size="18"/> Included in your plan</h2>
                @if (count($portal['modules']['included']))
                    <ul class="tick-list">@foreach ($portal['modules']['included'] as $m)<li>{{ $m }}</li>@endforeach</ul>
                @else<p class="muted">No modules listed for this plan.</p>@endif
                @if (count($portal['modules']['optional']))
                    <h3 class="muted small" style="margin-top:var(--space-3)">Optional (add-on)</h3>
                    <ul class="tick-list tick-list--muted">@foreach ($portal['modules']['optional'] as $m)<li>{{ $m }}</li>@endforeach</ul>
                @endif
            </div>
            <div class="card stack">
                <h2><x-icon name="sparkle" size="18"/> Available add-ons</h2>
                @forelse ($portal['addons'] as $addon)
                    <div class="list-row">
                        <span>{{ $addon->name }}</span>
                        <span class="muted small">{{ number_format($addon->price_minor / 100, 2) }} {{ $addon->currency }}@if($addon->billing_frequency)/{{ $addon->billing_frequency }}@endif</span>
                    </div>
                @empty
                    <p class="muted">No add-ons are offered for your plan right now.</p>
                @endforelse
                <p class="hint">To add capacity or an add-on, contact your account manager — paid entitlements can’t be changed here directly.</p>
            </div>
        </div>
    @endif

    {{-- Capacity usage (brief §25) --}}
    @if (count($portal['capacity']))
        <div class="card stack" style="margin-top:var(--space-5)">
            <h2><x-icon name="health" size="18"/> Capacity usage</h2>
            @foreach ($portal['capacity'] as $row)
                <div class="cap-row">
                    <div class="cap-row__head">
                        <strong>{{ $row['label'] }}</strong>
                        <span class="badge {{ $row['near'] ? 'badge--warn' : 'badge--muted' }}">{{ $row['usage'] }} / {{ $row['limit'] ?? '∞' }}</span>
                    </div>
                    <div class="progress"><div class="progress__bar" style="width:{{ $row['percent'] }}%"></div></div>
                </div>
            @endforeach
        </div>
    @endif

    {{-- Payment history (brief §25) --}}
    @if ($portal['payments']->isNotEmpty())
        <div class="card stack" style="margin-top:var(--space-5)">
            <h2><x-icon name="billing" size="18"/> Payment history</h2>
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Reference</th><th>Amount</th><th>Status</th><th>Date</th></tr></thead>
                    <tbody>
                    @foreach ($portal['payments'] as $pay)
                        <tr>
                            <td><code>{{ $pay->tx_ref }}</code></td>
                            <td class="mono">{{ number_format($pay->amount_minor / 100, 2) }} {{ $pay->currency }}</td>
                            <td><span class="badge {{ $pay->status === 'paid' ? 'badge--ok' : 'badge--muted' }}">{{ ucfirst($pay->status) }}</span></td>
                            <td class="muted small">{{ $pay->created_at?->format('M j, Y') }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    @if ($recentInvoices->isNotEmpty())
        <div class="card stack" style="margin-top:var(--space-5)">
            <h2><x-icon name="billing" size="18"/> Recent invoices</h2>
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Invoice</th><th>Amount</th><th>Status</th><th>Date</th></tr></thead>
                    <tbody>
                    @foreach ($recentInvoices as $inv)
                        <tr>
                            <td><code>{{ $inv->invoice_no }}</code></td>
                            <td class="mono">{{ number_format($inv->amount_minor / 100, 2) }} {{ $inv->currency }}</td>
                            <td><span class="badge {{ $inv->status === 'paid' ? 'badge--ok' : ($inv->status === 'open' ? 'badge--warn' : 'badge--muted') }}">{{ ucfirst($inv->status) }}</span></td>
                            <td class="muted small">{{ $inv->created_at?->format('M j, Y') }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
@endsection
