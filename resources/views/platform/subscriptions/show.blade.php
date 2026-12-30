@extends('layouts.app')
@section('title', 'Platform · Subscription')

@php
    $stateBadge = [
        'active' => 'badge--ok', 'trial' => 'badge--info', 'grace' => 'badge--warn',
        'restricted' => 'badge--warn', 'suspended' => 'badge--err', 'canceled' => 'badge--muted', 'expired' => 'badge--muted',
    ];
@endphp

@section('content')
    <div class="page-head">
        <div>
            <a class="back-link" href="{{ route('platform.subscriptions') }}"><x-icon name="arrow-left" size="15"/> Subscriptions</a>
            <h1>{{ $sub->tenant?->name }}</h1>
            <p class="muted">{{ $sub->planVersion?->plan?->name }} · v{{ $sub->planVersion?->version }} · {{ number_format(($sub->planVersion?->price_minor ?? 0) / 100, 2) }} {{ $sub->planVersion?->currency }}</p>
        </div>
        <span class="badge {{ $stateBadge[$sub->state] ?? 'badge--muted' }}">{{ ucfirst($sub->state) }}</span>
    </div>

    <div class="grid grid--2">
        <div class="card stack">
            <h2>Overview</h2>
            <table><tbody>
                <tr><td class="muted">State</td><td>{{ ucfirst($sub->state) }}</td></tr>
                <tr><td class="muted">Trial ends</td><td>{{ $sub->trial_ends_at?->toDateString() ?? '—' }}</td></tr>
                <tr><td class="muted">Current period end</td><td>{{ $sub->current_period_end?->toDateString() ?? '—' }}</td></tr>
            </tbody></table>
        </div>

        @if ($canManage)
            <div class="card stack">
                <h2>Manage</h2>

                <form method="POST" action="{{ route('platform.subscriptions.plan', $sub->id) }}" class="stack">
                    @csrf
                    <div class="field">
                        <label for="plan_version_id">Change package (published versions)</label>
                        <select id="plan_version_id" name="plan_version_id" required>
                            @foreach ($plans as $plan)
                                @foreach ($plan->versions as $pv)
                                    <option value="{{ $pv->id }}" @selected($pv->id === $sub->plan_version_id)>{{ $plan->name }} v{{ $pv->version }} — {{ number_format($pv->price_minor / 100, 2) }} {{ $pv->currency }}</option>
                                @endforeach
                            @endforeach
                        </select>
                    </div>
                    <input type="text" name="reason" placeholder="Reason (optional)">
                    <div class="btn-row"><button class="btn btn-accent btn-sm" type="submit">Apply upgrade / downgrade</button></div>
                </form>

                <hr>
                <form method="POST" action="{{ route('platform.subscriptions.grace', $sub->id) }}" class="btn-row">
                    @csrf
                    <input type="number" name="days" min="1" max="365" value="7" style="max-width:6rem" required>
                    <input type="text" name="reason" placeholder="Reason (optional)">
                    <button class="btn btn-ghost btn-sm" type="submit">Extend grace</button>
                </form>

                <hr>
                <form method="POST" action="{{ route('platform.subscriptions.state', $sub->id) }}" class="btn-row">
                    @csrf
                    <select name="state">
                        @foreach ($states as $s)
                            <option value="{{ $s }}" @selected($s === $sub->state)>{{ ucfirst($s) }}</option>
                        @endforeach
                    </select>
                    <input type="text" name="reason" placeholder="Reason (optional)">
                    <button class="btn btn-ghost btn-sm" type="submit">Set state</button>
                </form>

                <hr>
                <form method="POST" action="{{ route('platform.subscriptions.invoice', $sub->id) }}">
                    @csrf
                    <button class="btn btn-ghost btn-sm" type="submit"><x-icon name="billing" size="14"/> Generate open invoice</button>
                    <div class="hint">Creates an unpaid invoice; activation still requires verified payment.</div>
                </form>
            </div>
        @endif
    </div>

    <div class="card stack">
        <h2>Invoices</h2>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Invoice</th><th>Amount</th><th>Status</th><th>Paid at</th></tr></thead>
                <tbody>
                @forelse ($invoices as $inv)
                    <tr>
                        <td class="mono">{{ $inv->invoice_no }}</td>
                        <td class="mono">{{ number_format($inv->amount_minor / 100, 2) }} {{ $inv->currency }}</td>
                        <td><span class="badge {{ $inv->status === 'paid' ? 'badge--ok' : ($inv->status === 'void' ? 'badge--muted' : 'badge--warn') }}">{{ ucfirst($inv->status) }}</span></td>
                        <td class="small">{{ $inv->paid_at?->toDateTimeString() ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="muted">No invoices.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="card stack">
        <h2>Payment history</h2>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Tx ref</th><th>Amount</th><th>Status</th><th>Verified at</th></tr></thead>
                <tbody>
                @forelse ($payments as $p)
                    <tr>
                        <td class="mono small">{{ $p->tx_ref }}</td>
                        <td class="mono">{{ number_format($p->amount_minor / 100, 2) }} {{ $p->currency }}</td>
                        <td><span class="badge {{ in_array($p->status, ['verified','success']) ? 'badge--ok' : ($p->status === 'failed' ? 'badge--err' : 'badge--muted') }}">{{ ucfirst($p->status) }}</span></td>
                        <td class="small">{{ $p->verified_at?->toDateTimeString() ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="muted">No payment attempts.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="card stack">
        <h2>Subscription history</h2>
        <div class="table-wrap">
            <table>
                <thead><tr><th>When</th><th>Actor</th><th>Action</th><th>Reason</th></tr></thead>
                <tbody>
                @forelse ($history as $event)
                    <tr>
                        <td class="small muted">{{ $event->occurred_at?->format('Y-m-d H:i') }}</td>
                        <td>{{ $event->actor?->name ?? 'System' }}</td>
                        <td><code>{{ $event->action }}</code></td>
                        <td class="small muted">{{ $event->reason ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="muted">No history.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
