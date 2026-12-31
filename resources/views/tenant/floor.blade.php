@extends('layouts.app')
@section('title', 'Floor & tables — '.$tenant->name)
@section('content')
    <div class="card">
        <h1>Floor &amp; table management</h1>
        <p class="muted">{{ $tenant->name }} · seating areas, tables, QR codes and live status</p>
        @if (session('status'))<p class="pill">{{ session('status') }}</p>@endif
        @foreach ($errors->all() as $error)<p class="pill" style="background:#fde8e8;color:#9b1c1c">{{ $error }}</p>@endforeach
    </div>

    <div class="card">
        <h2>Seating areas</h2>
        <table>
            <tr><th>Area</th><th>Type</th><th>Order</th><th>Active</th></tr>
            @forelse ($areas as $a)
                <tr><td>{{ $a->name }}</td><td class="muted">{{ $a->type }}</td><td class="muted">{{ $a->display_order }}</td><td>{{ $a->is_active ? 'yes' : 'no' }}</td></tr>
            @empty
                <tr><td colspan="4" class="muted">No areas yet.</td></tr>
            @endforelse
        </table>
        <form class="inline" method="POST" action="{{ route('floor.areas.store') }}">@csrf
            <select name="outlet_id">@foreach ($outlets as $o)<option value="{{ $o->id }}">{{ $o->name }}</option>@endforeach</select>
            <input type="text" name="name" placeholder="Area name" required>
            <select name="type">@foreach ($areaTypes as $t)<option value="{{ $t }}">{{ $t }}</option>@endforeach</select>
            <input type="number" name="display_order" value="0" min="0" style="width:4rem">
            <button type="submit">Add area</button>
        </form>
    </div>

    <div class="card">
        <h2>Tables</h2>
        <table>
            <tr><th>Table</th><th>Area</th><th>Seats</th><th>Status</th><th>Reservable</th><th>Active</th><th>Actions</th></tr>
            @forelse ($tables as $t)
                <tr>
                    <td>{{ $t->name }}@if ($t->code)<br><span class="muted">{{ $t->code }}</span>@endif</td>
                    <td class="muted">{{ $t->area?->name ?? '—' }}</td>
                    <td class="muted">{{ $t->seats }}</td>
                    <td>
                        <form class="inline" method="POST" action="{{ route('floor.tables.status', $t) }}">@csrf
                            <select name="status" onchange="this.form.submit()">
                                @foreach ($statuses as $s)<option value="{{ $s }}" @selected($t->status === $s)>{{ $s }}</option>@endforeach
                            </select>
                        </form>
                    </td>
                    <td>{{ $t->reservable ? 'yes' : 'no' }}</td>
                    <td>{{ $t->is_active ? 'yes' : 'no' }}</td>
                    <td>
                        <form class="inline" method="POST" action="{{ route('floor.tables.qr', $t) }}">@csrf<button type="submit">New QR</button></form>
                        @if ($t->is_active)
                            <form class="inline" method="POST" action="{{ route('floor.tables.deactivate', $t) }}">@csrf<button type="submit">Deactivate</button></form>
                        @else
                            <form class="inline" method="POST" action="{{ route('floor.tables.activate', $t) }}">@csrf<button type="submit">Activate</button></form>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="7" class="muted">No tables yet.</td></tr>
            @endforelse
        </table>
        <form class="inline" method="POST" action="{{ route('floor.tables.store') }}">@csrf
            <select name="outlet_id">@foreach ($outlets as $o)<option value="{{ $o->id }}">{{ $o->name }}</option>@endforeach</select>
            <select name="dining_area_id"><option value="">(no area)</option>@foreach ($areas as $a)<option value="{{ $a->id }}">{{ $a->name }}</option>@endforeach</select>
            <input type="text" name="name" placeholder="Table name/number" required>
            <input type="text" name="code" placeholder="Code" style="width:5rem">
            <input type="number" name="seats" value="2" min="1" style="width:4rem">
            <label class="muted"><input type="checkbox" name="reservable" value="1" checked> reservable</label>
            <button type="submit">Add table</button>
        </form>
    </div>

    @if ($openOrders->isNotEmpty())
        <div class="card">
            <h2>Transfer an open order</h2>
            <form class="inline" method="POST" action="#" onsubmit="this.action=this.order.value;return true;">@csrf
                <select name="order">@foreach ($openOrders as $ord)<option value="{{ route('floor.orders.transfer', $ord) }}">{{ $ord->number }}</option>@endforeach</select>
                <select name="to_table_id">@foreach ($tables->where('is_active', true) as $t)<option value="{{ $t->id }}">{{ $t->name }}</option>@endforeach</select>
                <button type="submit">Transfer</button>
            </form>
        </div>
    @endif
@endsection
