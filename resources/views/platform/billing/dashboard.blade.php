@extends('layouts.app')
@section('title', 'Billing dashboard')

@php($m = $metrics)
@php($fmt = fn ($minor) => number_format($minor / 100, 2))

@section('content')
    <div class="page-head">
        <div><h1>Billing dashboard</h1><p class="muted">Verified revenue and recurring metrics · {{ $m['window']['from'] }} → {{ $m['window']['to'] }}</p></div>
    </div>

    <form method="GET" action="{{ route('platform.billing.dashboard') }}" class="row" style="gap:6px;margin-bottom:10px">
        <input type="date" name="from" value="{{ $from }}">
        <input type="date" name="to" value="{{ $to }}">
        <button class="btn btn--sm" type="submit">Apply</button>
    </form>

    <div class="grid grid--kpi">
        <div class="card"><div class="muted">Collected (window)</div><div style="font-size:22px;font-weight:700">{{ $fmt($m['collected_minor']) }}</div></div>
        <div class="card"><div class="muted">Outstanding</div><div style="font-size:22px;font-weight:700">{{ $fmt($m['outstanding_minor']) }}</div></div>
        <div class="card"><div class="muted">MRR</div><div style="font-size:22px;font-weight:700">{{ $fmt($m['mrr_minor']) }}</div></div>
        <div class="card"><div class="muted">ARR</div><div style="font-size:22px;font-weight:700">{{ $fmt($m['arr_minor']) }}</div></div>
        <div class="card"><div class="muted">Add-on MRR</div><div style="font-size:22px;font-weight:700">{{ $fmt($m['addon_mrr_minor']) }}</div></div>
        <div class="card"><div class="muted">Active subs</div><div style="font-size:22px;font-weight:700">{{ $m['active_subscriptions'] }}</div></div>
        <div class="card"><div class="muted">Trials</div><div style="font-size:22px;font-weight:700">{{ $m['trials'] }}</div></div>
        <div class="card"><div class="muted">Churned (window)</div><div style="font-size:22px;font-weight:700">{{ $m['churned_in_window'] }}</div></div>
    </div>

    <div class="card stack">
        <h2>Recurring revenue by package (monthly)</h2>
        @forelse ($m['revenue_by_package'] as $pkg => $minor)
            <div class="row between" style="border-bottom:1px solid var(--line);padding:6px 0"><span>{{ $pkg }}</span><strong>{{ $fmt($minor) }}</strong></div>
        @empty
            <p class="muted">No active subscriptions.</p>
        @endforelse
    </div>

    <div class="card stack" id="reports">
        <div class="row between"><h2>Financial reports</h2>
            @if ($canExport)
                <div class="row" style="gap:6px">
                    <a class="btn btn--sm" href="{{ route('platform.billing.export', ['report' => 'revenue', 'from' => $from, 'to' => $to]) }}">Revenue CSV</a>
                    <a class="btn btn--sm" href="{{ route('platform.billing.export', ['report' => 'outstanding']) }}">Outstanding CSV</a>
                    <a class="btn btn--sm" href="{{ route('platform.billing.export', ['report' => 'reconciliation', 'from' => $from, 'to' => $to]) }}">Reconciliation CSV</a>
                </div>
            @endif
        </div>
        <p class="muted">Revenue rows: {{ count($revenue) }} · Outstanding invoices: {{ count($outstanding) }} · Reconciliation rows: {{ count($reconciliation) }}</p>
        @php($gaps = collect($reconciliation)->where('has_receipt', 'MISSING'))
        @if ($gaps->isNotEmpty())
            <div class="alert alert--warn">{{ $gaps->count() }} paid invoice(s) have no matching receipt — investigate.</div>
        @endif
    </div>
@endsection
