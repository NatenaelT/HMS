@extends('layouts.app')
@section('title', 'Food delivery — '.$tenant->name)
@section('content')
    <div class="card">
        <h1>Food delivery &amp; tracking</h1>
        <p class="muted">{{ $tenant->name }} · delivery orders &amp; driver dispatch · ETB</p>
        @if (session('status'))<p class="pill">{{ session('status') }}</p>@endif
        @foreach ($errors->all() as $error)<p class="pill" style="background:#fde8e8;color:#9b1c1c">{{ $error }}</p>@endforeach
    </div>

    <div class="card">
        <h2>Orders</h2>
        <table>
            <tr><th>Ref</th><th>Customer</th><th>Address</th><th>Driver</th><th>Total</th><th>Status</th>@if ($canManage)<th></th>@endif</tr>
            @forelse ($orders as $o)
                <tr>
                    <td>{{ $o->reference }}</td>
                    <td>{{ $o->customer_name }}@if ($o->phone)<br><span class="muted">{{ $o->phone }}</span>@endif</td>
                    <td class="muted">{{ $o->address }}</td>
                    <td class="muted">{{ $o->driver_name ?? '—' }}</td>
                    <td>{{ number_format($o->total_minor / 100, 2) }}</td>
                    <td class="muted">{{ str_replace('_', ' ', $o->status) }}</td>
                    @if ($canManage)
                        <td>
                            @if ($o->status === 'received')
                                <form class="inline" method="POST" action="{{ route('delivery.transition', $o) }}">@csrf<input type="hidden" name="status" value="preparing"><button type="submit">Prepare</button></form>
                            @elseif ($o->status === 'preparing')
                                <form class="inline" method="POST" action="{{ route('delivery.driver', $o) }}">@csrf<input name="driver_name" placeholder="Driver" value="{{ $o->driver_name }}" style="width:100px" required><button type="submit">Assign</button></form>
                                <form class="inline" method="POST" action="{{ route('delivery.transition', $o) }}">@csrf<input type="hidden" name="status" value="out_for_delivery"><button type="submit">Dispatch</button></form>
                            @elseif ($o->status === 'out_for_delivery')
                                <form class="inline" method="POST" action="{{ route('delivery.transition', $o) }}">@csrf<input type="hidden" name="status" value="delivered"><button type="submit">Delivered</button></form>
                            @else
                                <span class="muted">—</span>
                            @endif
                        </td>
                    @endif
                </tr>
            @empty
                <tr><td colspan="{{ $canManage ? 7 : 6 }}" class="muted">No delivery orders yet.</td></tr>
            @endforelse
        </table>

        @if ($canManage)
            <h2 style="margin-top:16px">New delivery order</h2>
            <form method="POST" action="{{ route('delivery.store') }}">@csrf
                <div class="inline">
                    <input name="customer_name" placeholder="Customer" required>
                    <input name="phone" placeholder="Phone" style="width:110px">
                    <input name="address" placeholder="Delivery address" style="width:240px" required>
                    <input name="driver_name" placeholder="Driver (optional)" style="width:130px">
                </div>
                <table style="margin-top:8px">
                    <tr><th>Menu item</th><th>Or description</th><th>Qty</th><th>Unit price (if no item)</th></tr>
                    @for ($i = 0; $i < 3; $i++)
                        <tr>
                            <td>
                                <select name="items[{{ $i }}][menu_item_id]">
                                    <option value="">—</option>
                                    @foreach ($menuItems as $m)<option value="{{ $m->id }}">{{ $m->name }} ({{ number_format($m->base_price_minor / 100, 2) }})</option>@endforeach
                                </select>
                            </td>
                            <td><input name="items[{{ $i }}][description]" placeholder="Free text"></td>
                            <td><input name="items[{{ $i }}][quantity]" type="number" min="1" value="{{ $i === 0 ? 1 : '' }}" style="width:70px"></td>
                            <td><input name="items[{{ $i }}][unit_price]" type="number" step="0.01" min="0" style="width:110px"></td>
                        </tr>
                    @endfor
                </table>
                <button type="submit" style="margin-top:8px">Place order</button>
            </form>
        @endif
    </div>
@endsection
