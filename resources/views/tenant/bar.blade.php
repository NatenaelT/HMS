@extends('layouts.app')
@section('title', 'Bar — '.$tenant->name)
@section('content')
    <div class="card">
        <h1>Bar management</h1>
        <p class="muted">{{ $tenant->name }} · open tabs &amp; beverage lines · ETB</p>
        @if (session('status'))<p class="pill">{{ session('status') }}</p>@endif
        @foreach ($errors->all() as $error)<p class="pill" style="background:#fde8e8;color:#9b1c1c">{{ $error }}</p>@endforeach
    </div>

    <div class="card">
        <h2>Open a tab</h2>
        @if ($canManage)
            <form class="inline" method="POST" action="{{ route('bar.store') }}">@csrf
                <input name="name" placeholder="Tab name / guest" required>
                <input name="notes" placeholder="Notes (optional)">
                <button type="submit">Open tab</button>
            </form>
        @endif
    </div>

    @foreach ($tabs as $t)
        <div class="card">
            <h2 class="row between" style="align-items:center">
                <span>{{ $t->reference }} · {{ $t->name }}</span>
                <span class="status-chip status-chip--{{ $t->isOpen() ? 'ok' : 'muted' }}">{{ ucfirst($t->status) }}</span>
            </h2>
            <table>
                <tr><th>Item</th><th>Qty</th><th>Unit</th><th>Line</th></tr>
                @forelse ($t->items as $line)
                    <tr>
                        <td>{{ $line->description }}</td>
                        <td class="muted">{{ $line->quantity }}</td>
                        <td>{{ number_format($line->unit_price_minor / 100, 2) }}</td>
                        <td>{{ number_format($line->line_total_minor / 100, 2) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="muted">No items yet.</td></tr>
                @endforelse
                <tr><td colspan="3"><strong>Total</strong></td><td><strong>{{ number_format($t->total_minor / 100, 2) }}</strong></td></tr>
            </table>

            @if ($canManage && $t->isOpen())
                <form class="inline" method="POST" action="{{ route('bar.items.add', $t) }}" style="margin-top:10px">@csrf
                    <select name="menu_item_id">
                        <option value="">—</option>
                        @foreach ($menuItems as $m)<option value="{{ $m->id }}">{{ $m->name }} ({{ number_format($m->base_price_minor / 100, 2) }})</option>@endforeach
                    </select>
                    <input name="description" placeholder="Or description">
                    <input name="quantity" type="number" min="1" value="1" style="width:70px" required>
                    <input name="unit_price" type="number" step="0.01" min="0" placeholder="Unit (if no item)" style="width:120px">
                    <button type="submit">Add</button>
                </form>
                <div class="btn-row" style="margin-top:10px">
                    <form class="inline" method="POST" action="{{ route('bar.action', $t) }}">@csrf<input type="hidden" name="action" value="settle"><button class="btn-touch" type="submit">Settle</button></form>
                    <form class="inline" method="POST" action="{{ route('bar.action', $t) }}" data-confirm="Void this tab?">@csrf<input type="hidden" name="action" value="void"><button class="btn-danger btn-touch" type="submit">Void</button></form>
                </div>
            @endif
        </div>
    @endforeach
@endsection
