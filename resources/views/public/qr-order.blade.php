@extends('layouts.app')
@section('layout', 'plain')
@section('title', $outlet->name.' — '.$table->name)
@section('content')
    @php($money = fn ($m) => number_format(((int) $m) / 100, 2))
    <div class="card">
        <h1>{{ $outlet->name }}</h1>
        <p class="muted">{{ $tenant->name }} · {{ $table->name }}</p>
        @if (session('status'))<p class="pill">{{ session('status') }}</p>@endif
        @foreach ($errors->all() as $error)<p class="pill" style="background:#fde8e8;color:#9b1c1c">{{ $error }}</p>@endforeach
    </div>

    @if ($order)
        <div class="card">
            <h2>Your order</h2>
            <p class="muted">Status: {{ $order->requires_approval ? 'waiting for waiter confirmation' : 'confirmed' }} · total {{ $money($order->total_minor) }}</p>
            <div style="display:flex;gap:.5rem;flex-wrap:wrap;">
                <form class="inline" method="POST" action="{{ route('public.qr.waiter', $token) }}">@csrf<button type="submit">Call waiter</button></form>
                <form class="inline" method="POST" action="{{ route('public.qr.bill', $token) }}">@csrf<button type="submit">Request bill</button></form>
            </div>
        </div>
    @endif

    <form method="POST" action="{{ route('public.qr.submit', $token) }}">@csrf
        <input type="hidden" name="submission_key" value="{{ \Illuminate\Support\Str::uuid() }}">
        @forelse ($menu as $category => $items)
            <div class="card">
                <h2>{{ $category }}</h2>
                @foreach ($items as $i)
                    <div style="display:flex;gap:.6rem;align-items:center;justify-content:space-between;flex-wrap:wrap;padding:.3rem 0;border-bottom:1px solid #eef2f7;">
                        <div style="flex:1 1 60%;min-width:0;">
                            <strong>{{ $i->name }}</strong>@if ($i->name_am) <span class="muted">· {{ $i->name_am }}</span>@endif<br>
                            @if ($i->description)<span class="muted">{{ $i->description }}</span><br>@endif
                            @if (!empty($i->allergens))<span class="muted" style="font-size:.8rem;">Allergens: {{ implode(', ', $i->allergens) }}</span>@endif
                        </div>
                        <div style="text-align:right;white-space:nowrap;">
                            <div>{{ $money($i->sellingPriceMinor()) }}</div>
                            <input type="hidden" name="items[{{ $i->id }}][menu_item_id]" value="{{ $i->id }}">
                            <input type="number" name="items[{{ $i->id }}][quantity]" value="0" min="0" max="50" style="width:4rem" aria-label="Quantity for {{ $i->name }}">
                        </div>
                    </div>
                @endforeach
            </div>
        @empty
            <div class="card"><p class="muted">No items available right now.</p></div>
        @endforelse

        @if ($menu->isNotEmpty())
            <div class="card">
                <button type="submit">Place order</button>
                <p class="muted" style="font-size:.8rem;">A waiter confirms your order before it reaches the kitchen.</p>
            </div>
        @endif
    </form>
@endsection
