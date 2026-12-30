@extends('layouts.app')
@section('title', 'Minibar — '.$tenant->name)
@section('content')
    <div class="card">
        <h1>Minibar</h1>
        <p class="muted">{{ $tenant->name }} · catalogue and consumption posting · amounts in ETB</p>
        @if (session('status'))<p class="pill">{{ session('status') }}</p>@endif
        @foreach ($errors->all() as $error)<p class="pill" style="background:#fde8e8;color:#9b1c1c">{{ $error }}</p>@endforeach
        <p class="muted" style="margin-top:8px"><strong>{{ $pendingCount }}</strong> consumption(s) pending charge</p>
    </div>

    @if ($canManage)
        <div class="card">
            <h2>Post consumption</h2>
            <form class="inline" method="POST" action="{{ route('minibar.consumptions.post') }}">@csrf
                <select name="minibar_item_id" required>
                    <option value="">Select item…</option>
                    @foreach ($items->where('active', true) as $it)
                        <option value="{{ $it->id }}">{{ $it->name }} ({{ number_format($it->price_minor / 100, 2) }})</option>
                    @endforeach
                </select>
                <input name="location" placeholder="Room / unit" required>
                <input name="quantity" type="number" min="1" value="1" style="width:80px">
                <label class="muted"><input type="hidden" name="charge_to_folio" value="0"><input type="checkbox" name="charge_to_folio" value="1" checked> charge to folio</label>
                <button type="submit">Post</button>
            </form>
        </div>
    @endif

    <div class="card">
        <h2>Recent consumption</h2>
        <table>
            <tr><th>Item</th><th>Location</th><th>Qty</th><th>Total</th><th>Status</th>@if ($canManage)<th>Action</th>@endif</tr>
            @forelse ($consumptions as $c)
                <tr>
                    <td>{{ $c->item?->name ?? '—' }}</td>
                    <td class="muted">{{ $c->location }}</td>
                    <td>{{ $c->quantity }}</td>
                    <td>{{ number_format($c->total_minor / 100, 2) }}</td>
                    <td>{{ $c->status }}</td>
                    @if ($canManage)
                        <td>
                            @if ($c->status === 'pending')
                                <form class="inline" method="POST" action="{{ route('minibar.consumptions.update', $c) }}">@csrf
                                    <input type="hidden" name="action" value="charge"><button type="submit">Charge</button>
                                </form>
                                <form class="inline" method="POST" action="{{ route('minibar.consumptions.update', $c) }}">@csrf
                                    <input type="hidden" name="action" value="void"><button type="submit">Void</button>
                                </form>
                            @else<span class="muted">—</span>@endif
                        </td>
                    @endif
                </tr>
            @empty
                <tr><td colspan="{{ $canManage ? 6 : 5 }}" class="muted">No consumption posted.</td></tr>
            @endforelse
        </table>
    </div>

    <div class="card">
        <h2>Catalogue</h2>
        <table>
            <tr><th>Item</th><th>SKU</th><th>Category</th><th>Price</th><th>Par</th><th>Active</th></tr>
            @forelse ($items as $it)
                <tr>
                    <td>{{ $it->name }}</td>
                    <td class="muted">{{ $it->sku ?? '—' }}</td>
                    <td class="muted">{{ $it->category }}</td>
                    <td>{{ number_format($it->price_minor / 100, 2) }}</td>
                    <td class="muted">{{ $it->par_level }}</td>
                    <td>{{ $it->active ? 'yes' : 'no' }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="muted">No items yet.</td></tr>
            @endforelse
        </table>
        @if ($canManage)
            <form class="inline" method="POST" action="{{ route('minibar.items.store') }}" style="margin-top:12px">@csrf
                <input name="name" placeholder="Item name" required>
                <input name="sku" placeholder="SKU">
                <select name="category">@foreach ($categories as $cat)<option value="{{ $cat }}">{{ $cat }}</option>@endforeach</select>
                <input name="price" type="number" step="0.01" min="0" placeholder="Price" required style="width:110px">
                <input name="par_level" type="number" min="0" placeholder="Par" style="width:80px">
                <button type="submit">Add item</button>
            </form>
        @endif
    </div>
@endsection
