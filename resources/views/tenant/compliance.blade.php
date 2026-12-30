@extends('layouts.app')
@section('title', 'Quality & compliance — '.$tenant->name)
@section('content')
    <div class="card">
        <h1>Quality &amp; compliance</h1>
        <p class="muted">{{ $tenant->name }} · audits and inspections</p>
        @if (session('status'))<p class="pill">{{ session('status') }}</p>@endif
        @foreach ($errors->all() as $error)<p class="pill" style="background:#fde8e8;color:#9b1c1c">{{ $error }}</p>@endforeach
        <p class="muted" style="margin-top:8px"><strong>{{ $openCount }}</strong> audit(s) open</p>
    </div>

    @if ($canManage)
        <div class="card">
            <h2>Schedule an audit</h2>
            <form class="inline" method="POST" action="{{ route('compliance.audits.store') }}">@csrf
                <input name="title" placeholder="Audit title" required>
                <select name="type">@foreach ($types as $t)<option value="{{ $t }}">{{ $t }}</option>@endforeach</select>
                <input name="auditor" placeholder="Auditor">
                <input name="scheduled_for" type="date">
                <button type="submit">Schedule</button>
            </form>
        </div>
    @endif

    <div class="card">
        <h2>Audits</h2>
        <table>
            <tr><th>Ref</th><th>Title</th><th>Type</th><th>Scheduled</th><th>Status</th><th>Score</th>@if ($canManage)<th>Action</th>@endif</tr>
            @forelse ($audits as $a)
                <tr>
                    <td>{{ $a->reference }}</td>
                    <td>{{ $a->title }}</td>
                    <td class="muted">{{ $a->type }}</td>
                    <td class="muted">{{ $a->scheduled_for?->toDateString() ?? '—' }}</td>
                    <td>{{ str_replace('_',' ',$a->status) }}</td>
                    <td>{{ $a->score !== null ? $a->score.'%' : '—' }}</td>
                    @if ($canManage)
                        <td>
                            @php $next = \App\Domain\Compliance\Models\ComplianceAudit::TRANSITIONS[$a->status] ?? []; @endphp
                            @if (count($next))
                                <form class="inline" method="POST" action="{{ route('compliance.audits.transition', $a) }}">@csrf
                                    <select name="status">@foreach ($next as $to)<option value="{{ $to }}">{{ str_replace('_',' ',$to) }}</option>@endforeach</select>
                                    <input name="score" type="number" min="0" max="100" placeholder="Score" style="width:80px">
                                    <input name="findings" placeholder="Findings">
                                    <button type="submit">Update</button>
                                </form>
                            @else<span class="muted">—</span>@endif
                        </td>
                    @endif
                </tr>
            @empty
                <tr><td colspan="{{ $canManage ? 7 : 6 }}" class="muted">No audits yet.</td></tr>
            @endforelse
        </table>
    </div>
@endsection
