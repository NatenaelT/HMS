@extends('layouts.app')
@section('title', 'Platform · Health')

@section('content')
    <div class="page-head">
        <div>
            <h1>Platform health</h1>
            <p class="muted">Control-plane overview across every tenant.</p>
        </div>
    </div>

    <x-help area="platform.health" />

    <div class="grid grid--auto">
        <div class="stat"><div class="stat__label">Total tenants</div><div class="stat__value">{{ $tenantTotal }}</div></div>
        <div class="stat"><div class="stat__label">Active</div><div class="stat__value">{{ $tenantsByStatus['active'] ?? 0 }}</div></div>
        <div class="stat"><div class="stat__label">Suspended</div><div class="stat__value">{{ $tenantsByStatus['suspended'] ?? 0 }}</div></div>
        <div class="stat"><div class="stat__label">Active subscriptions</div><div class="stat__value">{{ ($subsByState['active'] ?? 0) + ($subsByState['trial'] ?? 0) + ($subsByState['grace'] ?? 0) }}</div></div>
    </div>

    <div class="grid grid--2" style="align-items:start">
        <div class="card stack">
            <h2><x-icon name="plans" size="18"/> Subscriptions by state</h2>
            @forelse ($subsByState as $state => $count)
                <div class="row between"><span class="badge badge--muted">{{ $state }}</span> <strong class="mono">{{ $count }}</strong></div>
            @empty
                <p class="muted">No subscriptions yet.</p>
            @endforelse
        </div>

        <div class="card stack">
            <h2><x-icon name="domains" size="18"/> Custom-domain pipeline</h2>
            @forelse ($domainsByStatus as $status => $count)
                <div class="row between">
                    <span class="badge {{ $status === 'active' ? 'badge--ok' : (in_array($status, ['failed']) ? 'badge--err' : 'badge--warn') }}">{{ $status }}</span>
                    <strong class="mono">{{ $count }}</strong>
                </div>
            @empty
                <p class="muted">No tenant domains registered.</p>
            @endforelse
        </div>
    </div>

    <div class="card stack">
        <h2><x-icon name="billing" size="18"/> Recent billing activity</h2>
        @if ($recentPayments->isEmpty())
            <p class="muted">No payment attempts recorded.</p>
        @else
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Reference</th><th>Amount</th><th>Status</th><th>When</th></tr></thead>
                    <tbody>
                    @foreach ($recentPayments as $p)
                        <tr>
                            <td><code>{{ $p->tx_ref }}</code></td>
                            <td class="mono">{{ number_format($p->amount_minor / 100, 2) }} {{ $p->currency }}</td>
                            <td><span class="badge {{ $p->status === 'verified' || $p->status === 'success' ? 'badge--ok' : ($p->status === 'failed' ? 'badge--err' : 'badge--muted') }}">{{ $p->status }}</span></td>
                            <td class="muted small">{{ $p->created_at?->diffForHumans() }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
@endsection
