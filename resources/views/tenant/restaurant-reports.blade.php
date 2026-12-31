@extends('layouts.app')
@section('title', 'Restaurant reports — '.$tenant->name)
@section('content')
    @php($m = fn ($v) => number_format(((int) $v) / 100, 2))
    <div class="card">
        <h1>Restaurant reports</h1>
        <p class="muted">{{ $tenant->name }} · {{ $from->format('Y-m-d') }} → {{ $to->format('Y-m-d') }}</p>
        <form class="inline" method="GET" action="{{ route('restaurant-reports.index') }}">
            <input type="date" name="from" value="{{ $from->format('Y-m-d') }}">
            <input type="date" name="to" value="{{ $to->format('Y-m-d') }}">
            <button type="submit">Apply</button>
        </form>
        <a href="{{ route('restaurant-reports.export.products', ['from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d')]) }}">Export products CSV</a>
    </div>

    <div class="card">
        <h2>Sales summary</h2>
        <table>
            <tr><th>Orders</th><td>{{ $summary['orders'] }}</td></tr>
            <tr><th>Gross</th><td>{{ $m($summary['gross_minor']) }}</td></tr>
            <tr><th>Discounts</th><td>{{ $m($summary['discount_minor']) }}</td></tr>
            <tr><th>Net sales</th><td>{{ $m($summary['net_minor']) }}</td></tr>
            <tr><th>Tax</th><td>{{ $m($summary['tax_minor']) }}</td></tr>
            <tr><th>Total collected</th><td>{{ $m($summary['total_minor']) }}</td></tr>
            <tr><th>Average order</th><td>{{ $m($summary['avg_order_minor']) }}</td></tr>
        </table>
    </div>

    <div class="card">
        <h2>Sales by product</h2>
        <table>
            <tr><th>Product</th><th>Qty</th><th>Revenue</th></tr>
            @forelse ($byProduct as $r)
                <tr><td>{{ $r['name'] }}</td><td class="muted">{{ $r['quantity'] }}</td><td>{{ $m($r['revenue_minor']) }}</td></tr>
            @empty
                <tr><td colspan="3" class="muted">No sales in range.</td></tr>
            @endforelse
        </table>
    </div>

    <div class="card">
        <h2>By channel &amp; payment</h2>
        <table>
            <tr><th>Order type</th><th>Total</th></tr>
            @foreach ($byChannel as $type => $total)<tr><td>{{ str_replace('_', ' ', $type) }}</td><td>{{ $m($total) }}</td></tr>@endforeach
        </table>
        <table>
            <tr><th>Payment method</th><th>Captured</th></tr>
            @foreach ($paymentMix as $method => $total)<tr><td>{{ $method }}</td><td>{{ $m($total) }}</td></tr>@endforeach
        </table>
    </div>

    <div class="card">
        <h2>Discounts, refunds &amp; delivery</h2>
        <table>
            <tr><th>Discounts</th><td>{{ $m($discountsRefunds['discount_minor']) }}</td></tr>
            <tr><th>Refunds</th><td>{{ $m($discountsRefunds['refund_minor']) }} ({{ $discountsRefunds['refund_count'] }})</td></tr>
            <tr><th>Delivery orders</th><td>{{ $delivery['orders'] }}</td></tr>
            <tr><th>Delivery revenue</th><td>{{ $m($delivery['revenue_minor']) }}</td></tr>
            <tr><th>Delivery fees</th><td>{{ $m($delivery['fees_minor']) }}</td></tr>
            <tr><th>COD collected</th><td>{{ $m($delivery['cod_collected_minor']) }}</td></tr>
        </table>
    </div>
@endsection
