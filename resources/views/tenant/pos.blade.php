@extends('layouts.app')
@section('title', 'POS — '.$tenant->name)
@section('content')
    <div class="card">
        <h1>Point of Sale</h1>
        <p class="muted">{{ $tenant->name }} · prices in ETB (minor units shown as whole birr)</p>
    </div>

    <div class="card">
        <h2>Shift</h2>
        @if ($openShift)
            <p>Open shift #{{ $openShift->id }} · float {{ number_format($openShift->opening_float_minor / 100, 2) }}</p>
            <form method="POST" action="{{ route('pos.shifts.close', $openShift) }}">@csrf
                <input type="hidden" name="counted_cash_minor" value="{{ $openShift->opening_float_minor }}">
                <button type="submit">Close shift (count = float, demo)</button>
            </form>
        @else
            <form method="POST" action="{{ route('pos.shifts.open') }}">@csrf
                <select name="outlet_id">@foreach ($outlets as $o)<option value="{{ $o->id }}">{{ $o->name }}</option>@endforeach</select>
                <input type="text" name="opening_float_minor" placeholder="Opening float (minor units)" value="100000">
                <button type="submit">Open shift</button>
            </form>
        @endif
    </div>

    <div class="card">
        <h2>Open an order</h2>
        <form method="POST" action="{{ route('pos.orders.open') }}">@csrf
            <select name="outlet_id">@foreach ($outlets as $o)<option value="{{ $o->id }}">{{ $o->name }}</option>@endforeach</select>
            <select name="type"><option value="dine_in">Dine-in</option><option value="takeaway">Takeaway</option><option value="counter">Counter</option></select>
            <select name="dining_table_id"><option value="">— table —</option>@foreach ($tables as $t)<option value="{{ $t->id }}">{{ $t->name }}</option>@endforeach</select>
            <button type="submit">Open order</button>
        </form>
    </div>

    @foreach ($openOrders as $order)
        <div class="card">
            <h2>{{ $order->number }} <span class="pill">{{ $order->status }}</span></h2>
            <table>
                <tr><th>Item</th><th>Qty</th><th>Line</th><th>State</th></tr>
                @foreach ($order->activeLines as $line)
                    <tr><td>{{ $line->name }}</td><td>{{ $line->quantity }}</td><td>{{ number_format($line->line_total_minor / 100, 2) }}</td><td>{{ $line->status }}</td></tr>
                @endforeach
                <tr><td colspan="2" class="muted">Subtotal</td><td colspan="2">{{ number_format($order->subtotal_minor / 100, 2) }}</td></tr>
                <tr><td colspan="2" class="muted">Discount</td><td colspan="2">{{ number_format($order->discount_minor / 100, 2) }}</td></tr>
                <tr><td colspan="2" class="muted">Tax</td><td colspan="2">{{ number_format($order->tax_minor / 100, 2) }}</td></tr>
                <tr><td colspan="2"><strong>Total</strong></td><td colspan="2"><strong>{{ number_format($order->total_minor / 100, 2) }}</strong></td></tr>
                <tr><td colspan="2" class="muted">Paid</td><td colspan="2">{{ number_format($order->paid_minor / 100, 2) }}</td></tr>
            </table>

            <h2 style="margin-top:14px">Add item</h2>
            <form method="POST" action="{{ route('pos.orders.items', $order) }}">@csrf
                <select name="menu_item_id">
                    @foreach ($menu as $items)@foreach ($items as $item)
                        <option value="{{ $item->id }}">{{ $item->name }} ({{ number_format($item->base_price_minor / 100, 2) }})</option>
                    @endforeach @endforeach
                </select>
                <input type="text" name="quantity" value="1" style="max-width:80px">
                <button type="submit">Add</button>
            </form>

            <div style="margin-top:12px; display:flex; gap:8px; flex-wrap:wrap">
                <form class="inline" method="POST" action="{{ route('pos.orders.send', $order) }}">@csrf<button class="btn-ghost" type="submit">Send to kitchen</button></form>
                <form class="inline" method="POST" action="{{ route('pos.orders.pay', $order) }}">@csrf
                    <select name="method"><option value="cash">Cash</option><option value="card_ref">Card</option><option value="mobile">Mobile</option></select>
                    <input type="text" name="amount_minor" placeholder="Amount (minor)" style="max-width:140px">
                    <button type="submit">Take payment</button>
                </form>
            </div>
        </div>
    @endforeach
@endsection
