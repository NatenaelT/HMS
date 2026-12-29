@extends('layouts.app')
@section('layout', 'plain')
@section('title', 'Your booking — '.$tenant->name)
@section('content')
    <div class="card">
        <h1>Booking confirmed</h1>
        <p class="muted">Thank you for booking with {{ $tenant->name }}.</p>
        <table>
            <tr><th>Confirmation</th><td>{{ $reservation->confirmation_number }}</td></tr>
            <tr><th>Room type</th><td>{{ optional($reservation->roomType)->name }}</td></tr>
            <tr><th>Arrival</th><td>{{ $reservation->arrival_date->toFormattedDateString() }}</td></tr>
            <tr><th>Departure</th><td>{{ $reservation->departure_date->toFormattedDateString() }}</td></tr>
            <tr><th>Nights</th><td>{{ $reservation->nights() }}</td></tr>
            <tr><th>Rate / night</th><td>{{ number_format($reservation->rate_minor / 100, 2) }} {{ $tenant->currency }}</td></tr>
            <tr><th>Status</th><td><span class="pill">{{ $reservation->status }}</span></td></tr>
        </table>
        <p class="muted" style="margin-top:12px">Keep this page's link to view your booking later. It is private to you.</p>
    </div>
@endsection
