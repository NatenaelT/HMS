@extends('layouts.app')
@section('title', 'Inventory — '.$tenant->name)
@section('content')
    <div class="card">
        <h1>Inventory &amp; stores</h1>
        <p class="muted">{{ $tenant->name }} · on-hand is computed from the movement ledger. Quantities in each item's base unit.</p>
    </div>

    <div class="card">
        <h2>Stock on hand</h2>
        <table>
            <tr>
                <th>Item</th>
                @foreach ($locations as $location)<th>{{ $location->name }}</th>@endforeach
                <th>Total</th>
            </tr>
            @forelse ($cards as $card)
                <tr>
                    <td>{{ $card['item']->name }} <span class="muted">({{ $card['item']->base_unit }})</span> @if ($card['low'])<span class="pill">low</span>@endif</td>
                    @foreach ($locations as $location)<td>{{ $card['byLocation'][$location->id] }}</td>@endforeach
                    <td><strong>{{ $card['total'] }}</strong></td>
                </tr>
            @empty
                <tr><td colspan="{{ $locations->count() + 2 }}" class="muted">No items yet.</td></tr>
            @endforelse
        </table>
    </div>

    <div class="card">
        <h2>Purchase orders</h2>
        @forelse ($purchaseOrders as $po)
            <h2 style="margin-top:10px">{{ $po->number }} · {{ optional($po->supplier)->name }} <span class="pill">{{ $po->status }}</span></h2>
            <form method="POST" action="{{ route('inventory.receive', $po) }}">@csrf
                <table>
                    <tr><th>Item</th><th>Ordered</th><th>Received</th><th>Receive now</th></tr>
                    @foreach ($po->lines as $line)
                        <tr>
                            <td>{{ optional($line->item)->name }}</td>
                            <td>{{ $line->ordered_qty_base }}</td>
                            <td>{{ $line->received_qty_base }}</td>
                            <td><input type="text" name="receipts[{{ $line->id }}]" placeholder="0" style="max-width:100px" @disabled(! $po->isReceivable())></td>
                        </tr>
                    @endforeach
                </table>
                @if ($po->isReceivable())<button type="submit" style="margin-top:8px">Receive goods</button>@endif
            </form>
        @empty
            <p class="muted">No purchase orders.</p>
        @endforelse
    </div>

    <div class="card">
        <h2>Stock counts</h2>
        <form method="POST" action="{{ route('inventory.counts.open') }}">@csrf
            <select name="stock_location_id">@foreach ($locations as $location)<option value="{{ $location->id }}">{{ $location->name }}</option>@endforeach</select>
            <button type="submit">Open blind count</button>
        </form>
        @foreach ($openCounts as $count)
            <h2 style="margin-top:12px">Count #{{ $count->id }} <span class="pill">{{ $count->status }}</span></h2>
            <form method="POST" action="{{ route('inventory.counts.approve', $count) }}">@csrf
                <table>
                    <tr><th>Item</th><th>Counted qty</th></tr>
                    @foreach ($cards as $card)
                        <tr>
                            <td>{{ $card['item']->name }}</td>
                            <td><input type="text" name="counted[{{ $card['item']->id }}]" placeholder="0" style="max-width:100px"></td>
                        </tr>
                    @endforeach
                </table>
                <button type="submit" style="margin-top:8px">Approve count &amp; post variance</button>
            </form>
        @endforeach
    </div>
@endsection
