@extends('layouts.app')
@section('title', 'Food safety — '.$tenant->name)
@section('content')
    <div class="card">
        <h1>Food safety (HACCP)</h1>
        <p class="muted">{{ $tenant->name }} · temperature, hygiene and cleaning checks</p>
        @if (session('status'))<p class="pill">{{ session('status') }}</p>@endif
        @foreach ($errors->all() as $error)<p class="pill" style="background:#fde8e8;color:#9b1c1c">{{ $error }}</p>@endforeach
        <p class="muted" style="margin-top:8px"><strong>{{ $failures }}</strong> failed check(s) on record</p>
    </div>

    @if ($canManage)
        <div class="card">
            <h2>Record a check</h2>
            <form class="inline" method="POST" action="{{ route('food-safety.checks.store') }}">@csrf
                <input name="area" placeholder="Area (e.g. Walk-in fridge)" required>
                <select name="check_type">@foreach ($types as $t)<option value="{{ $t }}">{{ $t }}</option>@endforeach</select>
                <input name="reading" type="number" step="0.1" placeholder="°C (if temp)" style="width:110px">
                <select name="passed"><option value="1">pass</option><option value="0">fail</option></select>
                <input name="threshold_note" placeholder="Threshold / target">
                <input name="corrective_action" placeholder="Corrective action (if failed)">
                <input name="checked_by" placeholder="Checked by">
                <button type="submit">Record</button>
            </form>
        </div>
    @endif

    <div class="card">
        <h2>Recent checks</h2>
        <table>
            <tr><th>When</th><th>Area</th><th>Type</th><th>Reading</th><th>Result</th><th>Corrective action</th></tr>
            @forelse ($checks as $c)
                <tr @if (! $c->passed) style="background:#fef2f2" @endif>
                    <td class="muted">{{ $c->checked_at?->format('Y-m-d H:i') ?? '—' }}</td>
                    <td>{{ $c->area }}</td>
                    <td class="muted">{{ $c->check_type }}</td>
                    <td>{{ $c->reading_tenths !== null ? number_format($c->reading_tenths / 10, 1).'°C' : '—' }}</td>
                    <td>{{ $c->passed ? 'pass' : 'FAIL' }}</td>
                    <td class="muted">{{ $c->corrective_action ?? '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="muted">No checks recorded.</td></tr>
            @endforelse
        </table>
    </div>
@endsection
