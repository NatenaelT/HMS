@extends('layouts.app')
@section('title', 'Front desk — '.$tenant->name)
@section('content')
    <div class="page-head">
        <div>
            <h1>Front desk</h1>
            <p class="muted">{{ $property->name }} · business date <strong>{{ $businessDate->toFormattedDateString() }}</strong></p>
        </div>
        <form method="POST" action="{{ route('frontdesk.nightaudit') }}" data-confirm="Run night audit and roll the business date?">@csrf
            <input type="hidden" name="property_id" value="{{ $property->id }}">
            <button type="submit">Run night audit &amp; roll date</button>
        </form>
    </div>

    <div class="card">
        <h2>New reservation</h2>
        <form method="POST" action="{{ route('frontdesk.book') }}">@csrf
            <input type="text" name="guest_name" placeholder="Guest name" required>
            <select name="room_type_id">
                @foreach ($roomTypes as $rt)
                    <option value="{{ $rt->id }}">{{ $rt->name }} — {{ number_format($rt->base_rate_minor / 100, 2) }}/night ({{ $rt->rooms->count() }} rooms)</option>
                @endforeach
            </select>
            <label class="muted">Arrival <input type="text" name="arrival_date" placeholder="YYYY-MM-DD"></label>
            <label class="muted">Departure <input type="text" name="departure_date" placeholder="YYYY-MM-DD"></label>
            <button type="submit">Book</button>
        </form>
    </div>

    <div class="card">
        <h2>Arrivals today ({{ $arrivals->count() }})</h2>
        <table>
            <tr><th>Confirmation</th><th>Room</th><th class="num">Nights</th><th class="num">Rate</th><th></th></tr>
            @forelse ($arrivals as $r)
                <tr>
                    <td>{{ $r->confirmation_number }}</td>
                    <td>{{ optional($r->room)->number }}</td>
                    <td class="num">{{ $r->nights() }}</td>
                    <td class="num">{{ number_format($r->rate_minor / 100, 2) }}</td>
                    <td>
                        <form class="inline" method="POST" action="{{ route('frontdesk.checkin', $r) }}">@csrf
                            <button class="btn-ghost" type="submit">Check in</button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="5" class="muted">No arrivals.</td></tr>
            @endforelse
        </table>
    </div>

    <div class="card">
        <h2>In house ({{ $inHouse->count() }})</h2>
        <table>
            <tr><th>Confirmation</th><th>Room</th><th class="num">Folio balance</th><th>Settle &amp; check out</th></tr>
            @forelse ($inHouse as $r)
                <tr>
                    <td>{{ $r->confirmation_number }}</td>
                    <td>{{ optional($r->room)->number }}</td>
                    <td class="num">{{ number_format(optional($r->folio)->balance_minor / 100, 2) }}</td>
                    <td>
                        <form class="inline" method="POST" action="{{ route('frontdesk.pay', $r) }}">@csrf
                            <select name="method"><option value="cash">Cash</option><option value="card_ref">Card</option></select>
                            <input type="text" name="amount_minor" placeholder="Amount (minor)" style="max-width:130px">
                            <button class="btn-ghost" type="submit">Post payment</button>
                        </form>
                        <form class="inline" method="POST" action="{{ route('frontdesk.checkout', $r) }}">@csrf
                            <button class="btn-sm" type="submit">Check out</button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="4" class="muted">No in-house guests.</td></tr>
            @endforelse
        </table>
    </div>
@endsection
