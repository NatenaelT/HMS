@extends('layouts.app')
@section('layout', 'plain')
@section('title', 'Book your stay — '.$tenant->name)
@section('content')
    <div class="card">
        <h1>{{ $hero?->title ?? 'Welcome to '.$tenant->name }}</h1>
        @if ($hero && $hero->body)
            <p>{{ $hero->body }}</p>
        @else
            <p class="muted">Check availability and book your stay. Secure confirmation, no account needed.</p>
        @endif
    </div>

    @if ($about && $about->body)
        <div class="card">
            <h2>{{ $about->title ?? 'About us' }}</h2>
            <p>{{ $about->body }}</p>
        </div>
    @endif

    <div class="card">
        <h2>Our rooms</h2>
        <table>
            <tr><th>Room type</th><th>Sleeps</th><th>From / night</th></tr>
            @foreach ($roomTypes as $rt)
                <tr><td>{{ $rt->name }}</td><td>{{ $rt->max_occupancy }}</td><td>{{ number_format($rt->base_rate_minor / 100, 2) }} {{ $tenant->currency }}</td></tr>
            @endforeach
        </table>
    </div>

    <div class="card">
        <h2>Request a booking</h2>
        <form method="POST" action="{{ route('public.booking.book') }}">@csrf
            <input type="text" name="guest_name" placeholder="Your name" value="{{ old('guest_name') }}" required>
            <input type="email" name="email" placeholder="Email (optional)" value="{{ old('email') }}">
            <select name="room_type_id">
                @foreach ($roomTypes as $rt)<option value="{{ $rt->id }}">{{ $rt->name }} — {{ number_format($rt->base_rate_minor / 100, 2) }}</option>@endforeach
            </select>
            <label class="muted">Arrival <input type="text" name="arrival_date" placeholder="YYYY-MM-DD" value="{{ old('arrival_date') }}"></label>
            <label class="muted">Departure <input type="text" name="departure_date" placeholder="YYYY-MM-DD" value="{{ old('departure_date') }}"></label>
            <button type="submit">Book now</button>
        </form>
    </div>
@endsection
