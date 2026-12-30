@extends('layouts.app')
@section('title', 'Gym & recreation — '.$tenant->name)
@section('content')
    <div class="card">
        <h1>Gym &amp; recreation</h1>
        <p class="muted">{{ $tenant->name }} · class schedule &amp; bookings</p>
        @if (session('status'))<p class="pill">{{ session('status') }}</p>@endif
        @foreach ($errors->all() as $error)<p class="pill" style="background:#fde8e8;color:#9b1c1c">{{ $error }}</p>@endforeach
    </div>

    <div class="card">
        <h2>Classes</h2>
        <table>
            <tr><th>When</th><th>Class</th><th>Instructor</th><th>Seats</th>@if ($canManage)<th>Book a member</th>@endif</tr>
            @forelse ($classes as $c)
                <tr>
                    <td>{{ $c->scheduled_for->format('Y-m-d H:i') }}<br><span class="muted">{{ $c->duration_minutes }} min</span></td>
                    <td>{{ $c->name }}</td>
                    <td class="muted">{{ $c->instructor ?? '—' }}</td>
                    <td class="muted">{{ $c->active_count }}/{{ $c->capacity }}</td>
                    @if ($canManage)
                        <td>
                            @if ($c->active_count < $c->capacity)
                                <form class="inline" method="POST" action="{{ route('recreation.book', $c) }}">@csrf
                                    <input name="member_name" placeholder="Member" required>
                                    <button type="submit">Book</button>
                                </form>
                            @else
                                <span class="muted">Full</span>
                            @endif
                        </td>
                    @endif
                </tr>
            @empty
                <tr><td colspan="{{ $canManage ? 5 : 4 }}" class="muted">No classes scheduled.</td></tr>
            @endforelse
        </table>

        @if ($canManage)
            <form class="inline" method="POST" action="{{ route('recreation.classes.store') }}" style="margin-top:12px">@csrf
                <input name="name" placeholder="Class name" required>
                <input name="instructor" placeholder="Instructor" style="width:130px">
                <input name="scheduled_for" type="datetime-local" required>
                <input name="duration_minutes" type="number" min="10" value="60" style="width:90px" required>
                <input name="capacity" type="number" min="1" value="12" style="width:90px" required>
                <button type="submit">Schedule class</button>
            </form>
        @endif
    </div>
@endsection
