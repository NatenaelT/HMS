@extends('layouts.app')
@section('title', 'Analytics — '.$tenant->name)
@section('content')
    <div class="card">
        <h1>Business intelligence</h1>
        <p class="muted">{{ $tenant->name }} · GL-sourced analytics · ETB</p>
        <form class="inline" method="GET" action="{{ route('analytics.index') }}" style="margin-top:8px">
            <label class="muted">From <input name="from" type="date" value="{{ $from }}"></label>
            <label class="muted">To <input name="to" type="date" value="{{ $to }}"></label>
            <button type="submit">Apply</button>
        </form>
    </div>

    <div class="card">
        <h2>Profit &amp; loss ({{ $pnl['period']['from'] }} → {{ $pnl['period']['to'] }})</h2>
        <table>
            <tr><th>Revenue</th><td>{{ number_format($pnl['revenue_minor'] / 100, 2) }}</td></tr>
            <tr><th>Expense</th><td>{{ number_format($pnl['expense_minor'] / 100, 2) }}</td></tr>
            <tr><th>Net</th><td><strong>{{ number_format($pnl['net_minor'] / 100, 2) }}</strong></td></tr>
        </table>
    </div>

    <div class="card">
        <h2>Revenue by account</h2>
        <table>
            <tr><th>Account</th><th>Amount</th></tr>
            @forelse ($revenueByAccount as $r)
                <tr><td>{{ $r['code'] }} · {{ $r['name'] }}</td><td>{{ number_format($r['amount_minor'] / 100, 2) }}</td></tr>
            @empty
                <tr><td colspan="2" class="muted">No posted revenue in this period.</td></tr>
            @endforelse
        </table>
        <p class="muted" style="margin-top:8px">Figures are read live from the posted general ledger, so they always reconcile to Finance.</p>
    </div>
@endsection
