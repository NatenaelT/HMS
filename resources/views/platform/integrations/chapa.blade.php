@extends('layouts.app')
@section('title', 'Chapa integration')
@section('layout', 'app')

@section('content')
<div class="page-head">
    <h1>Chapa payment integration</h1>
    <p class="muted">Subscription payment gateway status and reconciliation. Secrets are stored in the environment and never shown in full.</p>
</div>

<div class="card">
    <h2>Integration status</h2>
    <dl class="kv">
        <dt>Environment</dt>
        <dd><span class="pill">{{ strtoupper($driver) }}</span>
            @if ($driver === 'simulator')<span class="muted small">No real money is processed.</span>@endif
        </dd>
        <dt>API base URL</dt><dd class="mono">{{ $baseUrl ?: '—' }}</dd>
        <dt>Billing currency</dt><dd>{{ $currency }}</dd>
        <dt>Secret key</dt><dd class="mono">{{ $secretMasked ?? 'not set (simulator)' }}</dd>
        <dt>Webhook secret</dt><dd>{{ $webhookConfigured ? 'Configured' : 'Not set' }}</dd>
    </dl>

    @if ($canManage)
    <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:12px">
        <form method="POST" action="{{ route('platform.integrations.chapa.test') }}">@csrf
            <button class="btn btn-ghost btn-sm" type="submit">Test connectivity (no money)</button>
        </form>
        <form method="POST" action="{{ route('platform.integrations.chapa.retry') }}">@csrf
            <button class="btn btn-ghost btn-sm" type="submit">Retry reconciliation</button>
        </form>
    </div>
    @endif
</div>

<div class="card">
    <h2>Transactions by status</h2>
    @if ($statusCounts->isEmpty())
        <p class="muted">No payment attempts yet.</p>
    @else
        <div class="cm-chips">
            @foreach ($statusCounts as $status => $count)
                <span class="pill">{{ $status }}: {{ $count }}</span>
            @endforeach
        </div>
    @endif
</div>

<div class="card">
    <h2>Recent transactions</h2>
    <div class="cm-table-scroll">
        <table class="cm-table">
            <thead><tr><th>Reference</th><th>Amount</th><th>Status</th><th>Verified</th></tr></thead>
            <tbody>
                @forelse ($recentAttempts as $a)
                    <tr>
                        <td class="mono">{{ $a->tx_ref }}</td>
                        <td>{{ number_format($a->amount_minor / 100, 2) }} {{ $a->currency }}</td>
                        <td>{{ $a->status }}</td>
                        <td>{{ $a->verified_at?->diffForHumans() ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="muted">No transactions.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<div class="card">
    <h2>Recent webhook events</h2>
    <div class="cm-table-scroll">
        <table class="cm-table">
            <thead><tr><th>Event</th><th>Reference</th><th>Signature</th><th>Processed</th><th>Received</th></tr></thead>
            <tbody>
                @forelse ($recentEvents as $e)
                    <tr>
                        <td class="mono">{{ $e->event_id ?? '—' }}</td>
                        <td class="mono">{{ $e->tx_ref ?? '—' }}</td>
                        <td>{!! $e->signature_valid ? '<span class="cm-yes">valid</span>' : '<span class="cm-no">invalid</span>' !!}</td>
                        <td>{{ $e->processed ? 'yes' : 'no' }}</td>
                        <td>{{ $e->received_at?->diffForHumans() ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="muted">No webhook events.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>

<style>
    .kv{display:grid;grid-template-columns:200px 1fr;gap:8px 16px}
    .kv dt{color:#64748b}
    .cm-table{width:100%;border-collapse:collapse}
    .cm-table th,.cm-table td{border-bottom:1px solid rgba(0,0,0,.08);padding:8px 10px;text-align:left}
    .cm-table-scroll{overflow-x:auto}
    .cm-yes{color:#059669;font-weight:600}.cm-no{color:#dc2626;font-weight:600}
    .mono{font-family:ui-monospace,monospace;font-size:.85rem}
    @media(max-width:640px){.kv{grid-template-columns:1fr}}
</style>
@endsection
