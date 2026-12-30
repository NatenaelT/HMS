@extends('layouts.app')
@section('title', 'Laundry & valet — '.$tenant->name)
@section('content')
    <div class="card">
        <h1>Laundry &amp; valet</h1>
        <p class="muted">{{ $tenant->name }} · guest and in-house laundry orders · amounts in ETB</p>
        @if (session('status'))<p class="pill">{{ session('status') }}</p>@endif
        @foreach ($errors->all() as $error)<p class="pill" style="background:#fde8e8;color:#9b1c1c">{{ $error }}</p>@endforeach
        <p class="muted" style="margin-top:8px"><strong>{{ $openCount }}</strong> order(s) in progress</p>
    </div>

    <div class="card">
        <h2>Orders</h2>
        <form class="inline" method="GET" action="{{ route('laundry.index') }}" style="margin-bottom:10px">
            <select name="status" onchange="this.form.submit()">
                <option value="">All statuses</option>
                @foreach (['received','processing','ready','delivered','cancelled'] as $s)
                    <option value="{{ $s }}" @selected($filterStatus === $s)>{{ $s }}</option>
                @endforeach
            </select>
        </form>
        <table>
            <tr><th>Ref</th><th>Type</th><th>Customer / location</th><th>Items</th><th>Total</th><th>Status</th>@if ($canManage)<th>Action</th>@endif</tr>
            @forelse ($orders as $order)
                <tr>
                    <td>{{ $order->reference }}@if ($order->express) <span class="pill">express</span>@endif</td>
                    <td>{{ $order->type }}</td>
                    <td>{{ $order->customer_name ?? '—' }}<br><span class="muted">{{ $order->location ?? '' }}</span></td>
                    <td class="muted">{{ $order->items->sum('quantity') }} pc · {{ $order->items->count() }} line(s)</td>
                    <td>{{ number_format($order->total_minor / 100, 2) }}@if ($order->charge_to_folio) <span class="muted">→ folio</span>@endif</td>
                    <td>{{ $order->status }}</td>
                    @if ($canManage)
                        <td>
                            @php $next = \App\Domain\Laundry\Models\LaundryOrder::TRANSITIONS[$order->status] ?? []; @endphp
                            @if (count($next))
                                <form class="inline" method="POST" action="{{ route('laundry.orders.transition', $order) }}">@csrf
                                    <select name="status">@foreach ($next as $to)<option value="{{ $to }}">{{ $to }}</option>@endforeach</select>
                                    <button type="submit">Update</button>
                                </form>
                            @else<span class="muted">—</span>@endif
                        </td>
                    @endif
                </tr>
            @empty
                <tr><td colspan="{{ $canManage ? 7 : 6 }}" class="muted">No laundry orders.</td></tr>
            @endforelse
        </table>
    </div>

    @if ($canManage)
        <div class="card">
            <h2>Log an order</h2>
            <form method="POST" action="{{ route('laundry.orders.store') }}">@csrf
                <div class="inline" style="margin-bottom:10px">
                    <select name="type">@foreach ($types as $t)<option value="{{ $t }}">{{ $t }}</option>@endforeach</select>
                    <input name="customer_name" placeholder="Guest / customer">
                    <input name="location" placeholder="Room / department">
                    <input name="promised_at" type="datetime-local">
                    <label class="muted"><input type="hidden" name="express" value="0"><input type="checkbox" name="express" value="1"> express</label>
                    <label class="muted"><input type="hidden" name="charge_to_folio" value="0"><input type="checkbox" name="charge_to_folio" value="1"> charge to folio</label>
                </div>
                <table>
                    <tr><th>Item</th><th>Service</th><th>Qty</th><th>Unit price</th></tr>
                    @for ($i = 0; $i < 4; $i++)
                        <tr>
                            <td><input name="items[{{ $i }}][description]" placeholder="e.g. Shirt"></td>
                            <td><select name="items[{{ $i }}][service]">@foreach ($services as $svc)<option value="{{ $svc }}">{{ str_replace('_',' ',$svc) }}</option>@endforeach</select></td>
                            <td><input name="items[{{ $i }}][quantity]" type="number" min="1" value="1" style="width:70px"></td>
                            <td><input name="items[{{ $i }}][unit_price]" type="number" step="0.01" min="0" placeholder="0.00" style="width:110px"></td>
                        </tr>
                    @endfor
                </table>
                <input name="notes" placeholder="Notes" style="margin-top:10px;width:100%">
                <div style="margin-top:10px"><button type="submit">Log order</button></div>
                <p class="muted" style="margin-top:6px">Fill at least one item row. The total is computed from the lines.</p>
            </form>
        </div>
    @endif
@endsection
