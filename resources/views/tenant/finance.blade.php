@extends('layouts.app')
@section('title', 'Finance — '.$tenant->name)
@section('content')
    <div class="card">
        <h1>Finance &amp; control</h1>
        <p class="muted">{{ $tenant->name }} · {{ $from->toFormattedDateString() }} – {{ $to->toFormattedDateString() }} · amounts in ETB</p>
        <a class="btn" href="{{ route('finance.export.daily', ['from' => $from->toDateString(), 'to' => $to->toDateString()]) }}">Export daily revenue (CSV)</a>
    </div>

    <div class="card">
        <h2>Daily revenue</h2>
        <table>
            <tr><th>Date</th><th class="num">Revenue</th><th class="num">Tax</th></tr>
            @forelse ($daily as $row)
                <tr><td>{{ $row["date"] }}</td><td class="num">{{ number_format($row["revenue_minor"] / 100, 2) }}</td><td class="num">{{ number_format($row["tax_minor"] / 100, 2) }}</td></tr>
            @empty
                <tr><td colspan="3" class="muted">No postings in range.</td></tr>
            @endforelse
            <tr><td><strong>Tax collected</strong></td><td></td><td><strong>{{ number_format($tax / 100, 2) }}</strong></td></tr>
        </table>
    </div>

    <div class="card">
        <h2>Payment mix</h2>
        <table>
            <tr><th>Account</th><th class="num">Net received</th></tr>
            @forelse ($paymentMix as $name => $amount)
                <tr><td>{{ $name }}</td><td>{{ number_format($amount / 100, 2) }}</td></tr>
            @empty
                <tr><td colspan="2" class="muted">No payments in range.</td></tr>
            @endforelse
        </table>
    </div>

    <div class="card">
        <h2>Accounts payable aging</h2>
        <table>
            <tr><th class="num">Current</th><th class="num">1–30 days</th><th class="num">60+ days</th><th class="num">Total outstanding</th></tr>
            <tr>
                <td>{{ number_format($apAging['current'] / 100, 2) }}</td>
                <td>{{ number_format($apAging['overdue_30'] / 100, 2) }}</td>
                <td>{{ number_format($apAging['overdue_60_plus'] / 100, 2) }}</td>
                <td><strong>{{ number_format($apAging['total'] / 100, 2) }}</strong></td>
            </tr>
        </table>

        <h2 style="margin-top:14px">Enter supplier invoice</h2>
        <form method="POST" action="{{ route('finance.invoices.enter') }}">@csrf
            <select name="supplier_id">@foreach ($suppliers as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach</select>
            <select name="purchase_order_id"><option value="">— no PO —</option>@foreach ($purchaseOrders as $po)<option value="{{ $po->id }}">{{ $po->number }}</option>@endforeach</select>
            <input type="text" name="number" placeholder="Invoice #" required>
            <input type="text" name="subtotal_minor" placeholder="Subtotal (minor)">
            <input type="text" name="tax_minor" placeholder="Tax (minor)">
            <input type="text" name="invoice_date" placeholder="YYYY-MM-DD">
            <input type="text" name="due_date" placeholder="Due YYYY-MM-DD">
            <button type="submit">Record</button>
        </form>

        <table style="margin-top:12px">
            <tr><th>Invoice</th><th>Status</th><th class="num">Outstanding</th><th>Pay</th></tr>
            @foreach ($invoices as $inv)
                <tr>
                    <td>{{ $inv->number }}</td>
                    <td><x-status :value="$inv->status"/></td>
                    <td>{{ number_format($inv->outstandingMinor() / 100, 2) }}</td>
                    <td>
                        <form class="inline" method="POST" action="{{ route('finance.invoices.pay', $inv) }}">@csrf
                            <input type="text" name="amount_minor" placeholder="Amount" style="max-width:110px">
                            <select name="method"><option value="bank">Bank</option><option value="cash">Cash</option></select>
                            <button class="btn-ghost" type="submit">Pay</button>
                        </form>
                    </td>
                </tr>
            @endforeach
        </table>
    </div>

    <div class="card">
        <h2>Accounting periods</h2>
        <form method="POST" action="{{ route('finance.periods.lock') }}">@csrf
            <input type="text" name="label" placeholder="YYYY-MM">
            <input type="text" name="reason" placeholder="Reason">
            <button type="submit">Lock period</button>
        </form>
        <table style="margin-top:10px">
            <tr><th>Period</th><th>Range</th><th>Status</th><th></th></tr>
            @foreach ($periods as $p)
                <tr>
                    <td>{{ $p->label }}</td>
                    <td>{{ $p->start_date->toDateString() }} – {{ $p->end_date->toDateString() }}</td>
                    <td><x-status :value="$p->status"/></td>
                    <td>
                        @if ($p->isLocked())
                            <form class="inline" method="POST" action="{{ route('finance.periods.reopen', $p) }}">@csrf
                                <input type="text" name="reason" placeholder="Reason" style="max-width:140px">
                                <button class="btn-ghost" type="submit">Reopen</button>
                            </form>
                        @endif
                    </td>
                </tr>
            @endforeach
        </table>
    </div>
@endsection
