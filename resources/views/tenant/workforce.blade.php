@extends('layouts.app')
@section('title', 'Workforce — '.$tenant->name)
@section('content')
    <div class="card">
        <h1>Workforce management</h1>
        <p class="muted">{{ $tenant->name }} · leave requests &amp; published roster</p>
        @if (session('status'))<p class="pill">{{ session('status') }}</p>@endif
        @foreach ($errors->all() as $error)<p class="pill" style="background:#fde8e8;color:#9b1c1c">{{ $error }}</p>@endforeach
    </div>

    <div class="card">
        <h2>Leave requests</h2>
        <table>
            <tr><th>Employee</th><th>Type</th><th>Dates</th><th>Status</th><th>Reason</th>@if ($canManage)<th></th>@endif</tr>
            @forelse ($leave as $l)
                <tr>
                    <td>{{ $l->employee?->name ?? '—' }}</td>
                    <td class="muted">{{ $l->type }}</td>
                    <td class="muted">{{ $l->starts_on->toDateString() }} → {{ $l->ends_on->toDateString() }}</td>
                    <td><x-status :value="$l->status"/></td>
                    <td class="muted">{{ $l->reason ?? '—' }}</td>
                    @if ($canManage)
                        <td>
                            @if ($l->status === 'pending')
                                <form class="inline" method="POST" action="{{ route('workforce.leave.decide', $l) }}">@csrf<input type="hidden" name="decision" value="approved"><button type="submit">Approve</button></form>
                                <form class="inline" method="POST" action="{{ route('workforce.leave.decide', $l) }}">@csrf<input type="hidden" name="decision" value="rejected"><button type="submit">Reject</button></form>
                            @else
                                <span class="muted">—</span>
                            @endif
                        </td>
                    @endif
                </tr>
            @empty
                <tr><td colspan="{{ $canManage ? 6 : 5 }}" class="muted">No leave requests yet.</td></tr>
            @endforelse
        </table>
        @if ($canManage)
            <form class="inline" method="POST" action="{{ route('workforce.leave.request') }}" style="margin-top:12px">@csrf
                <select name="employee_id" required>
                    <option value="">Employee…</option>
                    @foreach ($employees as $e)<option value="{{ $e->id }}">{{ $e->name }}</option>@endforeach
                </select>
                <select name="type">@foreach ($types as $t)<option value="{{ $t }}">{{ $t }}</option>@endforeach</select>
                <input name="starts_on" type="date" required>
                <input name="ends_on" type="date" required>
                <input name="reason" placeholder="Reason (optional)" style="width:160px">
                <button type="submit">Request leave</button>
            </form>
            @if ($employees->isEmpty())<p class="muted" style="margin-top:8px">Add employees in the HR console first.</p>@endif
        @endif
    </div>

    <div class="card">
        <h2>Upcoming roster <span class="muted" style="font-size:13px">(scheduled in HR)</span></h2>
        <table>
            <tr><th>Employee</th><th>Start</th><th>End</th><th>Status</th></tr>
            @forelse ($roster as $s)
                <tr>
                    <td>{{ $s->employee?->name ?? '—' }}</td>
                    <td class="muted">{{ $s->starts_at->format('Y-m-d H:i') }}</td>
                    <td class="muted">{{ $s->ends_at->format('Y-m-d H:i') }}</td>
                    <td><x-status :value="$s->status"/></td>
                </tr>
            @empty
                <tr><td colspan="4" class="muted">No shifts scheduled. Add them in the HR console.</td></tr>
            @endforelse
        </table>
    </div>
@endsection
