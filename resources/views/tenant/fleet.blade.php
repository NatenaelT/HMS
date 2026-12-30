@extends('layouts.app')
@section('title', 'Transportation & fleet — '.$tenant->name)
@section('content')
    <div class="card">
        <h1>Transportation &amp; fleet</h1>
        <p class="muted">{{ $tenant->name }} · vehicles &amp; guest trips</p>
        @if (session('status'))<p class="pill">{{ session('status') }}</p>@endif
        @foreach ($errors->all() as $error)<p class="pill" style="background:#fde8e8;color:#9b1c1c">{{ $error }}</p>@endforeach
    </div>

    <div class="card">
        <h2>Fleet</h2>
        <table>
            <tr><th>Vehicle</th><th>Plate</th><th>Type</th><th>Capacity</th><th>Status</th>@if ($canManage)<th></th>@endif</tr>
            @forelse ($vehicles as $v)
                <tr>
                    <td>{{ $v->name }}</td>
                    <td class="muted">{{ $v->plate ?? '—' }}</td>
                    <td class="muted">{{ $v->type }}</td>
                    <td class="muted">{{ $v->capacity }}</td>
                    <td class="muted">{{ $v->status }}</td>
                    @if ($canManage)
                        <td>
                            <form class="inline" method="POST" action="{{ route('fleet.vehicles.status', $v) }}">@csrf
                                <select name="status">@foreach ($statuses as $s)<option value="{{ $s }}" @selected($s === $v->status)>{{ $s }}</option>@endforeach</select>
                                <button type="submit">Set</button>
                            </form>
                        </td>
                    @endif
                </tr>
            @empty
                <tr><td colspan="{{ $canManage ? 6 : 5 }}" class="muted">No vehicles yet.</td></tr>
            @endforelse
        </table>
        @if ($canManage)
            <form class="inline" method="POST" action="{{ route('fleet.vehicles.store') }}" style="margin-top:12px">@csrf
                <input name="name" placeholder="Vehicle name" required>
                <input name="plate" placeholder="Plate" style="width:100px">
                <select name="type">@foreach ($types as $t)<option value="{{ $t }}">{{ $t }}</option>@endforeach</select>
                <input name="capacity" type="number" min="1" value="4" style="width:80px" required>
                <button type="submit">Add vehicle</button>
            </form>
        @endif
    </div>

    <div class="card">
        <h2>Trips</h2>
        <table>
            <tr><th>When</th><th>Vehicle</th><th>Guest</th><th>Route</th><th>Pax</th><th>Status</th>@if ($canManage)<th></th>@endif</tr>
            @forelse ($trips as $t)
                <tr>
                    <td>{{ $t->scheduled_for->format('Y-m-d H:i') }}</td>
                    <td>{{ $t->vehicle?->name ?? '—' }}</td>
                    <td>{{ $t->guest_name }}</td>
                    <td class="muted">{{ $t->pickup }} → {{ $t->dropoff }}</td>
                    <td class="muted">{{ $t->passengers }}</td>
                    <td class="muted">{{ $t->status }}</td>
                    @if ($canManage)
                        <td>
                            @if ($t->status === 'scheduled')
                                <form class="inline" method="POST" action="{{ route('fleet.trips.transition', $t) }}">@csrf<input type="hidden" name="status" value="dispatched"><button type="submit">Dispatch</button></form>
                            @elseif ($t->status === 'dispatched')
                                <form class="inline" method="POST" action="{{ route('fleet.trips.transition', $t) }}">@csrf<input type="hidden" name="status" value="completed"><button type="submit">Complete</button></form>
                            @else
                                <span class="muted">—</span>
                            @endif
                        </td>
                    @endif
                </tr>
            @empty
                <tr><td colspan="{{ $canManage ? 7 : 6 }}" class="muted">No trips yet.</td></tr>
            @endforelse
        </table>
        @if ($canManage)
            <form class="inline" method="POST" action="{{ route('fleet.trips.store') }}" style="margin-top:12px">@csrf
                <select name="fleet_vehicle_id" required>
                    <option value="">Vehicle…</option>
                    @foreach ($vehicles as $v)<option value="{{ $v->id }}">{{ $v->name }} ({{ $v->capacity }} seats)</option>@endforeach
                </select>
                <input name="guest_name" placeholder="Guest" required>
                <input name="pickup" placeholder="Pickup" required>
                <input name="dropoff" placeholder="Drop-off" required>
                <input name="scheduled_for" type="datetime-local" required>
                <input name="passengers" type="number" min="1" value="1" style="width:70px" required>
                <button type="submit">Book trip</button>
            </form>
            @if ($vehicles->isEmpty())<p class="muted" style="margin-top:8px">Add a vehicle first.</p>@endif
        @endif
    </div>
@endsection
