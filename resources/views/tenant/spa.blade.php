@extends('layouts.app')
@section('title', 'Spa & wellness — '.$tenant->name)
@section('content')
    <div class="card">
        <h1>Spa &amp; wellness</h1>
        <p class="muted">{{ $tenant->name }} · treatments &amp; appointments · ETB</p>
        @if (session('status'))<p class="pill">{{ session('status') }}</p>@endif
        @foreach ($errors->all() as $error)<p class="pill" style="background:#fde8e8;color:#9b1c1c">{{ $error }}</p>@endforeach
    </div>

    <div class="card">
        <h2>Treatments</h2>
        <table>
            <tr><th>Treatment</th><th>Duration</th><th>Price</th><th>Active</th></tr>
            @forelse ($treatments as $t)
                <tr>
                    <td>{{ $t->name }}</td>
                    <td class="muted">{{ $t->duration_minutes }} min</td>
                    <td>{{ number_format($t->price_minor / 100, 2) }}</td>
                    <td class="muted">{{ $t->active ? 'yes' : 'no' }}</td>
                </tr>
            @empty
                <tr><td colspan="4" class="muted">No treatments yet.</td></tr>
            @endforelse
        </table>
        @if ($canManage)
            <form class="inline" method="POST" action="{{ route('spa.treatments.store') }}" style="margin-top:12px">@csrf
                <input name="name" placeholder="Treatment name" required>
                <input name="duration_minutes" type="number" min="5" value="60" style="width:90px" required>
                <input name="price" type="number" step="0.01" min="0" placeholder="Price" style="width:110px" required>
                <button type="submit">Add treatment</button>
            </form>
        @endif
    </div>

    <div class="card">
        <h2>Appointments</h2>
        <table>
            <tr><th>When</th><th>Treatment</th><th>Guest</th><th>Therapist</th><th>Price</th><th>Status</th>@if ($canManage)<th></th>@endif</tr>
            @forelse ($appointments as $a)
                <tr>
                    <td>{{ $a->scheduled_for->format('Y-m-d H:i') }}</td>
                    <td>{{ $a->service?->name ?? '—' }}</td>
                    <td>{{ $a->guest_name }}</td>
                    <td class="muted">{{ $a->therapist ?? '—' }}</td>
                    <td>{{ number_format($a->price_minor / 100, 2) }}</td>
                    <td class="muted">{{ $a->status }}</td>
                    @if ($canManage)
                        <td>
                            @if ($a->status === 'booked')
                                <form class="inline" method="POST" action="{{ route('spa.appointments.transition', $a) }}">@csrf<input type="hidden" name="status" value="completed"><button type="submit">Complete</button></form>
                                <form class="inline" method="POST" action="{{ route('spa.appointments.transition', $a) }}">@csrf<input type="hidden" name="status" value="no_show"><button type="submit">No-show</button></form>
                            @else
                                <span class="muted">—</span>
                            @endif
                        </td>
                    @endif
                </tr>
            @empty
                <tr><td colspan="{{ $canManage ? 7 : 6 }}" class="muted">No appointments yet.</td></tr>
            @endforelse
        </table>
        @if ($canManage)
            <form class="inline" method="POST" action="{{ route('spa.appointments.store') }}" style="margin-top:12px">@csrf
                <select name="spa_service_id" required>
                    <option value="">Treatment…</option>
                    @foreach ($treatments as $t)<option value="{{ $t->id }}">{{ $t->name }} ({{ number_format($t->price_minor / 100, 2) }})</option>@endforeach
                </select>
                <input name="guest_name" placeholder="Guest" required>
                <input name="therapist" placeholder="Therapist" style="width:120px">
                <input name="scheduled_for" type="datetime-local" required>
                <button type="submit">Book</button>
            </form>
            @if ($treatments->isEmpty())<p class="muted" style="margin-top:8px">Add a treatment first.</p>@endif
        @endif
    </div>
@endsection
