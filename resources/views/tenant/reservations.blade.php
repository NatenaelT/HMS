@extends('layouts.app')
@section('title', 'Table reservations — '.$tenant->name)
@section('content')
    <div class="page-head">
        <div>
            <h1>Table reservations</h1>
            <p class="muted">{{ $tenant->name }} · dining reservation book</p>
        </div>
    </div>
    @if (session('status'))<div class="status">{{ session('status') }}</div>@endif
    @foreach ($errors->all() as $error)<div class="alert alert--err">{{ $error }}</div>@endforeach

    <div class="card">
        <h2>Upcoming &amp; recent</h2>
        <table>
            <tr><th>When</th><th>Table</th><th>Guest</th><th>Party</th><th>Status</th>@if ($canManage)<th></th>@endif</tr>
            @forelse ($reservations as $r)
                <tr>
                    <td>{{ $r->reserved_for->format('Y-m-d H:i') }}<br><span class="muted">{{ $r->duration_minutes }} min</span></td>
                    <td>{{ $r->table?->name ?? '—' }}</td>
                    <td>{{ $r->guest_name }}@if ($r->guest_phone)<br><span class="muted">{{ $r->guest_phone }}</span>@endif</td>
                    <td class="muted">{{ $r->party_size }}</td>
                    <td><x-status :value="$r->status"/></td>
                    @if ($canManage)
                        <td>
                            @if ($r->status === 'booked')
                                <form class="inline" method="POST" action="{{ route('reservations.transition', $r) }}">@csrf<input type="hidden" name="status" value="seated"><button class="btn-sm" type="submit">Seat</button></form>
                                <form class="inline" method="POST" action="{{ route('reservations.transition', $r) }}">@csrf<input type="hidden" name="status" value="no_show"><button class="btn-ghost btn-sm" type="submit">No-show</button></form>
                            @elseif ($r->status === 'seated')
                                <form class="inline" method="POST" action="{{ route('reservations.transition', $r) }}">@csrf<input type="hidden" name="status" value="completed"><button class="btn-sm" type="submit">Complete</button></form>
                            @else
                                <span class="muted">—</span>
                            @endif
                        </td>
                    @endif
                </tr>
            @empty
                <tr><td colspan="{{ $canManage ? 6 : 5 }}" class="muted">No reservations yet.</td></tr>
            @endforelse
        </table>

        @if ($canManage)
            <form class="inline" method="POST" action="{{ route('reservations.store') }}" style="margin-top:12px">@csrf
                <select name="dining_table_id" required>
                    <option value="">Table…</option>
                    @foreach ($tables as $t)<option value="{{ $t->id }}">{{ $t->name }} ({{ $t->seats }} seats)</option>@endforeach
                </select>
                <input name="guest_name" placeholder="Guest name" required>
                <input name="guest_phone" placeholder="Phone" style="width:110px">
                <input name="party_size" type="number" min="1" placeholder="Party" style="width:80px" required>
                <input name="reserved_for" type="datetime-local" required>
                <input name="duration_minutes" type="number" min="15" value="90" style="width:90px" required>
                <button type="submit">Book</button>
            </form>
            @if ($tables->isEmpty())<p class="muted" style="margin-top:8px">No dining tables defined yet — add them in the restaurant setup first.</p>@endif
        @endif
    </div>
@endsection
