@extends('layouts.app')
@section('title', 'Sustainability — '.$tenant->name)
@section('content')
    <div class="card">
        <h1>Sustainability</h1>
        <p class="muted">{{ $tenant->name }} · utility consumption and ESG tracking</p>
        @if (session('status'))<p class="pill">{{ session('status') }}</p>@endif
        @foreach ($errors->all() as $error)<p class="pill" style="background:#fde8e8;color:#9b1c1c">{{ $error }}</p>@endforeach
        @if (count($totals))
            <p class="muted" style="margin-top:8px">
                @foreach ($totals as $utility => $total)<strong>{{ $utility }}</strong>: {{ number_format($total) }} &nbsp; @endforeach
            </p>
        @endif
    </div>

    @if ($canManage)
        <div class="card">
            <h2>Record a reading</h2>
            <form class="inline" method="POST" action="{{ route('sustainability.readings.store') }}">@csrf
                <select name="utility">@foreach ($utilities as $u)<option value="{{ $u }}">{{ $u }}</option>@endforeach</select>
                <input name="location" placeholder="Location / meter">
                <input name="value_units" type="number" min="0" placeholder="Value" required style="width:110px">
                <select name="unit">@foreach ($units as $un)<option value="{{ $un }}">{{ $un }}</option>@endforeach</select>
                <input name="period_start" type="date" required>
                <input name="period_end" type="date" required>
                <input name="recorded_by" placeholder="Recorded by">
                <button type="submit">Record</button>
            </form>
        </div>
    @endif

    <div class="card">
        <h2>Readings</h2>
        <table>
            <tr><th>Period</th><th>Utility</th><th>Location</th><th>Value</th><th>Unit</th></tr>
            @forelse ($readings as $r)
                <tr>
                    <td class="muted">{{ $r->period_start?->toDateString() }} → {{ $r->period_end?->toDateString() }}</td>
                    <td>{{ $r->utility }}</td>
                    <td class="muted">{{ $r->location ?? '—' }}</td>
                    <td>{{ number_format($r->value_units) }}</td>
                    <td class="muted">{{ $r->unit }}</td>
                </tr>
            @empty
                <tr><td colspan="5" class="muted">No readings recorded.</td></tr>
            @endforelse
        </table>
    </div>
@endsection
