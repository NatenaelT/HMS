@extends('layouts.app')
@section('title', 'Concierge — '.$tenant->name)
@section('content')
    <div class="card">
        <h1>Concierge &amp; guest requests</h1>
        <p class="muted">{{ $tenant->name }} · log, assign and track guest service requests</p>
        @if (session('status'))<p class="pill">{{ session('status') }}</p>@endif
        @foreach ($errors->all() as $error)<p class="pill" style="background:#fde8e8;color:#9b1c1c">{{ $error }}</p>@endforeach
        <p class="muted" style="margin-top:8px"><strong>{{ $openCount }}</strong> open request(s)</p>
    </div>

    <div class="card">
        <h2>Requests</h2>
        <form class="inline" method="GET" action="{{ route('concierge.index') }}" style="margin-bottom:10px">
            <select name="status" onchange="this.form.submit()">
                <option value="">All statuses</option>
                @foreach (['open','in_progress','completed','cancelled'] as $s)
                    <option value="{{ $s }}" @selected($filterStatus === $s)>{{ str_replace('_',' ',$s) }}</option>
                @endforeach
            </select>
        </form>
        <table>
            <tr><th>Ref</th><th>Request</th><th>Priority</th><th>Category</th><th>Guest / location</th><th>Assignee</th><th>Status</th>@if ($canManage)<th>Action</th>@endif</tr>
            @forelse ($requests as $r)
                <tr>
                    <td>{{ $r->reference }}</td>
                    <td>{{ $r->title }}</td>
                    <td>{{ $r->priority }}</td>
                    <td class="muted">{{ str_replace('_',' ',$r->category) }}</td>
                    <td class="muted">{{ $r->guest_name ?? '—' }}<br>{{ $r->location ?? '' }}</td>
                    <td class="muted">{{ $r->assignee?->name ?? 'Unassigned' }}</td>
                    <td>{{ str_replace('_',' ',$r->status) }}</td>
                    @if ($canManage)
                        <td>
                            @php $next = \App\Domain\Concierge\Models\ConciergeRequest::TRANSITIONS[$r->status] ?? []; @endphp
                            @if (count($next))
                                <form class="inline" method="POST" action="{{ route('concierge.requests.transition', $r) }}">@csrf
                                    <select name="status">@foreach ($next as $to)<option value="{{ $to }}">{{ str_replace('_',' ',$to) }}</option>@endforeach</select>
                                    <button type="submit">Update</button>
                                </form>
                                @if ($r->isOpen() && $employees->count())
                                    <form class="inline" method="POST" action="{{ route('concierge.requests.assign', $r) }}">@csrf
                                        <select name="employee_id">@foreach ($employees as $e)<option value="{{ $e->id }}">{{ $e->name }}</option>@endforeach</select>
                                        <button type="submit">Assign</button>
                                    </form>
                                @endif
                            @else<span class="muted">—</span>@endif
                        </td>
                    @endif
                </tr>
            @empty
                <tr><td colspan="{{ $canManage ? 8 : 7 }}" class="muted">No requests.</td></tr>
            @endforelse
        </table>
    </div>

    @if ($canManage)
        <div class="card">
            <h2>Log a request</h2>
            <form class="inline" method="POST" action="{{ route('concierge.requests.store') }}">@csrf
                <input name="title" placeholder="What does the guest need?" required>
                <select name="category">@foreach ($categories as $c)<option value="{{ $c }}">{{ str_replace('_',' ',$c) }}</option>@endforeach</select>
                <select name="priority">@foreach ($priorities as $p)<option value="{{ $p }}" @selected($p==='normal')>{{ $p }}</option>@endforeach</select>
                <input name="guest_name" placeholder="Guest">
                <input name="location" placeholder="Room / location">
                <select name="assigned_to"><option value="">Unassigned</option>@foreach ($employees as $e)<option value="{{ $e->id }}">{{ $e->name }}</option>@endforeach</select>
                <input name="due_at" type="datetime-local">
                <button type="submit">Log request</button>
            </form>
        </div>
    @endif
@endsection
