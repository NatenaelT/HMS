@extends('layouts.app')
@section('title', 'Room service — '.$tenant->name)
@section('content')
    <div class="page-head">
        <div>
            <h1>Room service</h1>
            <p class="muted">{{ $tenant->name }} · in-room dining orders · ETB</p>
        </div>
    </div>
    @if (session('status'))<div class="status">{{ session('status') }}</div>@endif
    @foreach ($errors->all() as $error)<div class="alert alert--err">{{ $error }}</div>@endforeach

    <div class="card">
        <h2>Orders</h2>
        <table>
            <tr><th>Ref</th><th>Room</th><th>Guest</th><th>Items</th><th class="num">Total</th><th>Folio</th><th>Status</th>@if ($canManage)<th></th>@endif</tr>
            @forelse ($orders as $o)
                <tr>
                    <td>{{ $o->reference }}</td>
                    <td>{{ $o->room_number }}</td>
                    <td class="muted">{{ $o->guest_name ?? '—' }}</td>
                    <td class="muted">{{ $o->items->sum('quantity') }} ({{ $o->items->count() }} lines)</td>
                    <td class="num">{{ number_format($o->total_minor / 100, 2) }}</td>
                    <td class="muted">{{ $o->charge_to_folio ? 'yes' : 'no' }}</td>
                    <td><x-status :value="$o->status"/></td>
                    @if ($canManage)
                        <td>
                            @if ($o->status === 'received')
                                <form class="inline" method="POST" action="{{ route('room-service.transition', $o) }}">@csrf<input type="hidden" name="status" value="preparing"><button class="btn-sm" type="submit">Prepare</button></form>
                                <form class="inline" method="POST" action="{{ route('room-service.transition', $o) }}">@csrf<input type="hidden" name="status" value="cancelled"><button class="btn-danger btn-sm" type="submit">Cancel</button></form>
                            @elseif ($o->status === 'preparing')
                                <form class="inline" method="POST" action="{{ route('room-service.transition', $o) }}">@csrf<input type="hidden" name="status" value="delivered"><button class="btn-sm" type="submit">Deliver</button></form>
                            @else
                                <span class="muted">—</span>
                            @endif
                        </td>
                    @endif
                </tr>
            @empty
                <tr><td colspan="{{ $canManage ? 8 : 7 }}" class="muted">No orders yet.</td></tr>
            @endforelse
        </table>

        @if ($canManage)
            <h2 style="margin-top:16px">New order</h2>
            <form method="POST" action="{{ route('room-service.store') }}">@csrf
                <div class="inline">
                    <input name="room_number" placeholder="Room no." style="width:90px" required>
                    <input name="guest_name" placeholder="Guest (optional)">
                    <label class="muted"><input type="checkbox" name="charge_to_folio" value="1" checked> charge to folio</label>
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
                <p class="muted" style="margin-top:6px">Leave a row's quantity blank to skip it. Pick a menu item to snapshot its price, or type a description and a unit price.</p>
            </form>
        @endif
    </div>
@endsection
