@extends('layouts.app')
@section('title', 'KDS — '.$tenant->name)
@section('content')
    <div class="card">
        <h1>Kitchen Display</h1>
        <p class="muted">{{ $tenant->name }} · tickets advance New → Accepted → Preparing → Ready → Served</p>
    </div>

    @forelse ($tickets as $ticket)
        <div class="card">
            <h2>Ticket #{{ $ticket->id }} · {{ optional($ticket->order)->number }} <span class="pill">{{ $ticket->status }}</span></h2>
            <table>
                @foreach ($ticket->lines as $tl)
                    <tr><td>{{ optional($tl->orderLine)->quantity }}×</td><td>{{ optional($tl->orderLine)->name }}</td><td class="muted">{{ optional($tl->orderLine)->notes }}</td></tr>
                @endforeach
            </table>
            <div style="margin-top:10px; display:flex; gap:8px; flex-wrap:wrap">
                @foreach (['accepted' => 'Accept', 'preparing' => 'Start', 'ready' => 'Ready', 'served' => 'Served'] as $to => $label)
                    <form class="inline" method="POST" action="{{ route('kds.advance', $ticket) }}">@csrf
                        <input type="hidden" name="to" value="{{ $to }}">
                        <button class="btn-ghost" type="submit">{{ $label }}</button>
                    </form>
                @endforeach
            </div>
        </div>
    @empty
        <div class="card"><p class="muted">No active tickets.</p></div>
    @endforelse
@endsection
