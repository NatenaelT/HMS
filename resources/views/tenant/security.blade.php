@extends('layouts.app')
@section('title', 'Security & incidents — '.$tenant->name)
@section('content')
    <div class="card">
        <h1>Security &amp; incidents</h1>
        <p class="muted">{{ $tenant->name }} · log, investigate and resolve incidents</p>
        @if (session('status'))<p class="pill">{{ session('status') }}</p>@endif
        @foreach ($errors->all() as $error)<p class="pill" style="background:#fde8e8;color:#9b1c1c">{{ $error }}</p>@endforeach
        <p class="muted" style="margin-top:8px"><strong>{{ $openCount }}</strong> open incident(s)</p>
    </div>

    <div class="card">
        <h2>Incidents</h2>
        <form class="inline" method="GET" action="{{ route('security.index') }}" style="margin-bottom:10px">
            <select name="status" onchange="this.form.submit()">
                <option value="">All statuses</option>
                @foreach (['reported','investigating','resolved','closed'] as $s)
                    <option value="{{ $s }}" @selected($filterStatus === $s)>{{ $s }}</option>
                @endforeach
            </select>
        </form>
        <table>
            <tr><th>Ref</th><th>Incident</th><th>Severity</th><th>Type</th><th>Location</th><th>Assignee</th><th>Status</th>@if ($canManage)<th>Action</th>@endif</tr>
            @forelse ($incidents as $i)
                <tr>
                    <td>{{ $i->reference }}@if ($i->authorities_notified) <span class="pill">authorities</span>@endif</td>
                    <td>{{ $i->title }}</td>
                    <td>{{ $i->severity }}</td>
                    <td class="muted">{{ str_replace('_',' ',$i->type) }}</td>
                    <td class="muted">{{ $i->location ?? '—' }}</td>
                    <td class="muted">{{ $i->assignee?->name ?? 'Unassigned' }}</td>
                    <td>{{ $i->status }}</td>
                    @if ($canManage)
                        <td>
                            @php $next = \App\Domain\Security\Models\SecurityIncident::TRANSITIONS[$i->status] ?? []; @endphp
                            @if (count($next))
                                <form class="inline" method="POST" action="{{ route('security.incidents.transition', $i) }}">@csrf
                                    <select name="status">@foreach ($next as $to)<option value="{{ $to }}">{{ $to }}</option>@endforeach</select>
                                    <input name="action_taken" placeholder="Action taken">
                                    <button type="submit">Update</button>
                                </form>
                                @if (in_array($i->status, ['reported','investigating']) && $employees->count())
                                    <form class="inline" method="POST" action="{{ route('security.incidents.assign', $i) }}">@csrf
                                        <select name="employee_id">@foreach ($employees as $e)<option value="{{ $e->id }}">{{ $e->name }}</option>@endforeach</select>
                                        <button type="submit">Assign</button>
                                    </form>
                                @endif
                            @else<span class="muted">—</span>@endif
                        </td>
                    @endif
                </tr>
            @empty
                <tr><td colspan="{{ $canManage ? 8 : 7 }}" class="muted">No incidents logged.</td></tr>
            @endforelse
        </table>
    </div>

    @if ($canManage)
        <div class="card">
            <h2>Log an incident</h2>
            <form class="inline" method="POST" action="{{ route('security.incidents.store') }}">@csrf
                <input name="title" placeholder="What happened?" required>
                <select name="type">@foreach ($types as $t)<option value="{{ $t }}">{{ str_replace('_',' ',$t) }}</option>@endforeach</select>
                <select name="severity">@foreach ($severities as $sv)<option value="{{ $sv }}" @selected($sv==='minor')>{{ $sv }}</option>@endforeach</select>
                <input name="location" placeholder="Location">
                <select name="assigned_to"><option value="">Unassigned</option>@foreach ($employees as $e)<option value="{{ $e->id }}">{{ $e->name }}</option>@endforeach</select>
                <input name="reported_by" placeholder="Reported by">
                <input name="occurred_at" type="datetime-local">
                <label class="muted"><input type="hidden" name="authorities_notified" value="0"><input type="checkbox" name="authorities_notified" value="1"> authorities notified</label>
                <button type="submit">Log incident</button>
            </form>
        </div>
    @endif
@endsection
