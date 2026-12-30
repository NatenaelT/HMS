@extends('layouts.app')
@section('title', 'Platform · Subscriptions')

@php
    $stateBadge = [
        'active' => 'badge--ok', 'trial' => 'badge--info', 'grace' => 'badge--warn',
        'restricted' => 'badge--warn', 'suspended' => 'badge--err', 'canceled' => 'badge--muted', 'expired' => 'badge--muted',
    ];
@endphp

@section('content')
    <div class="page-head">
        <div>
            <h1>Subscriptions</h1>
            <p class="muted">Every tenant's subscription, its state and renewal date.</p>
        </div>
    </div>

    <form method="GET" action="{{ route('platform.subscriptions') }}" class="card stack">
        <div class="form-row">
            <div class="field">
                <label for="state">State</label>
                <select id="state" name="state" onchange="this.form.submit()">
                    <option value="">All states</option>
                    @foreach ($states as $s)
                        <option value="{{ $s }}" @selected($filterState === $s)>{{ ucfirst($s) }}</option>
                    @endforeach
                </select>
            </div>
        </div>
    </form>

    <div class="card stack">
        <div class="table-wrap">
            <table>
                <thead><tr><th>Tenant</th><th>Package</th><th>Version</th><th>State</th><th>Renews</th><th></th></tr></thead>
                <tbody>
                @forelse ($subscriptions as $sub)
                    <tr>
                        <td>{{ $sub->tenant?->name ?? '—' }}</td>
                        <td>{{ $sub->planVersion?->plan?->name ?? '—' }}</td>
                        <td>v{{ $sub->planVersion?->version ?? '—' }}</td>
                        <td><span class="badge {{ $stateBadge[$sub->state] ?? 'badge--muted' }}">{{ ucfirst($sub->state) }}</span></td>
                        <td class="small">{{ $sub->current_period_end?->toDateString() ?? '—' }}</td>
                        <td class="num"><a class="btn btn-ghost btn-sm" href="{{ route('platform.subscriptions.show', $sub->id) }}">Manage</a></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="muted">No subscriptions match.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
