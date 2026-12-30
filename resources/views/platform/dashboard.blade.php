@extends('layouts.app')
@section('title', 'Platform · Dashboard')

@php
    $money = fn ($minor) => number_format(($minor ?? 0) / 100, 2);
    $stateBadge = [
        'active' => 'badge--ok', 'trial' => 'badge--info', 'grace' => 'badge--warn',
        'restricted' => 'badge--warn', 'suspended' => 'badge--err', 'canceled' => 'badge--muted',
        'expired' => 'badge--muted',
    ];
@endphp

@section('content')
    <div class="page-head">
        <div>
            <h1>Platform dashboard</h1>
            <p class="muted">Live control-plane metrics across all tenants.</p>
        </div>
    </div>

    <x-help area="platform.dashboard" />

    <div class="grid grid--auto">
        <div class="card stat"><span class="stat__label">Total tenants</span><span class="stat__value">{{ $m['tenant_total'] }}</span></div>
        <div class="card stat"><span class="stat__label">Active subscriptions</span><span class="stat__value">{{ $m['active_subscriptions'] }}</span></div>
        <div class="card stat"><span class="stat__label">Trials</span><span class="stat__value">{{ $m['trial_subscriptions'] }}</span></div>
        <div class="card stat"><span class="stat__label">Expiring ≤30d</span><span class="stat__value">{{ $m['expiring_soon'] }}</span></div>
        <div class="card stat"><span class="stat__label">MRR</span><span class="stat__value">{{ $money($m['mrr_minor']) }}</span><span class="stat__label">{{ $m['currency'] }}</span></div>
        <div class="card stat"><span class="stat__label">ARR</span><span class="stat__value">{{ $money($m['arr_minor']) }}</span><span class="stat__label">{{ $m['currency'] }}</span></div>
        <div class="card stat"><span class="stat__label">Outstanding invoices</span><span class="stat__value">{{ $m['invoices_outstanding'] }}</span><span class="stat__label">{{ $money($m['invoices_outstanding_minor']) }} {{ $m['currency'] }}</span></div>
        <div class="card stat"><span class="stat__label">Verified payments</span><span class="stat__value">{{ $m['verified_payments'] }}</span></div>
        <div class="card stat"><span class="stat__label">Registered modules</span><span class="stat__value">{{ $m['modules_total'] }}</span><span class="stat__label">{{ $m['modules_commercial'] }} sellable</span></div>
        <div class="card stat"><span class="stat__label">Enrolled devices</span><span class="stat__value">{{ $m['devices_total'] }}</span></div>
        <div class="card stat"><span class="stat__label">Edge sites</span><span class="stat__value">{{ $m['edge_sites'] }}</span></div>
        <div class="card stat"><span class="stat__label">Scheduler</span><span class="stat__value">{{ $m['heartbeat_at'] ? 'OK' : '—' }}</span><span class="stat__label">{{ $m['heartbeat_at'] ? \Illuminate\Support\Carbon::parse($m['heartbeat_at'])->diffForHumans() : 'no heartbeat' }}</span></div>
    </div>

    <div class="grid grid--2">
        <div class="card stack">
            <h2>Subscriptions by state</h2>
            <div class="table-wrap">
                <table><tbody>
                @forelse ($m['subs_by_state'] as $state => $count)
                    <tr><td><span class="badge {{ $stateBadge[$state] ?? 'badge--muted' }}">{{ ucfirst($state) }}</span></td><td class="num">{{ $count }}</td></tr>
                @empty
                    <tr><td class="muted">No subscriptions yet</td></tr>
                @endforelse
                </tbody></table>
            </div>
        </div>
        <div class="card stack">
            <h2>Subscription distribution (by package)</h2>
            <div class="table-wrap">
                <table><tbody>
                @forelse ($m['subscription_distribution'] as $plan => $count)
                    <tr><td>{{ $plan }}</td><td class="num">{{ $count }}</td></tr>
                @empty
                    <tr><td class="muted">No active subscriptions</td></tr>
                @endforelse
                </tbody></table>
            </div>
        </div>
    </div>

    <div class="card stack">
        <div class="row between">
            <h2>Tenants</h2>
            <form method="GET" action="{{ route('platform.dashboard') }}" class="btn-row">
                <select name="state" onchange="this.form.submit()">
                    <option value="">All states</option>
                    @foreach ($allStates as $s)
                        <option value="{{ $s }}" @selected($filters['state'] === $s)>{{ ucfirst($s) }}</option>
                    @endforeach
                </select>
                <noscript><button class="btn btn-ghost btn-sm" type="submit">Filter</button></noscript>
            </form>
        </div>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Tenant</th><th>Plan</th><th>Subscription</th><th>Expires</th></tr></thead>
                <tbody>
                @forelse ($m['tenant_rows'] as $row)
                    <tr>
                        <td><a href="{{ route('platform.tenants.show', $row['tenant']) }}">{{ $row['tenant']->name }}</a></td>
                        <td>{{ $row['plan'] ?? '—' }}</td>
                        <td>@if ($row['subscription_state'])<span class="badge {{ $stateBadge[$row['subscription_state']] ?? 'badge--muted' }}">{{ ucfirst($row['subscription_state']) }}</span>@else <span class="muted">none</span>@endif</td>
                        <td>{{ $row['expires_at']?->toDateString() ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="muted">No tenants match.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="card stack">
        <h2>Recent administrative activity</h2>
        <div class="table-wrap">
            <table>
                <thead><tr><th>When</th><th>Actor</th><th>Action</th><th>Resource</th></tr></thead>
                <tbody>
                @forelse ($m['recent_activity'] as $event)
                    <tr>
                        <td class="muted small">{{ $event->occurred_at?->diffForHumans() }}</td>
                        <td>{{ $event->actor?->name ?? 'System' }}</td>
                        <td><code>{{ $event->action }}</code></td>
                        <td class="muted small">{{ $event->resource_type }}{{ $event->resource_id ? ' #'.$event->resource_id : '' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="muted">No recent activity.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <a class="btn btn-ghost btn-sm" href="{{ route('platform.audit') }}">View full audit log</a>
    </div>
@endsection
