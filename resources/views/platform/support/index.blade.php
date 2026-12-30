@extends('layouts.app')
@section('title', 'Support desk')

@section('content')
    <div class="page-head"><div><h1>Support desk</h1><p class="muted">Customer support tickets across all tenants.</p></div></div>

    @if (session('status'))<div class="alert alert--ok">{{ session('status') }}</div>@endif

    <div class="card stack">
        <div class="row" style="gap:6px">
            <a class="btn btn--sm" href="{{ route('platform.support') }}">All</a>
            @foreach ($statuses as $s)<a class="btn btn--sm" href="{{ route('platform.support', ['status' => $s]) }}">{{ ucfirst($s) }}</a>@endforeach
        </div>
        @forelse ($tickets as $t)
            <div class="row between" style="border-bottom:1px solid var(--line);padding:8px 0">
                <div>
                    <a href="{{ route('platform.support.show', $t->id) }}" style="font-weight:600">{{ $t->reference }} · {{ $t->subject }}</a>
                    <p class="muted" style="margin:4px 0 0">{{ $t->tenant->name ?? '—' }} · {{ ucfirst($t->priority) }}
                        @if ($t->slaBreached()) · <span class="badge badge--warn">SLA overdue</span>@endif
                        @if ($t->assignee) · {{ $t->assignee->name }}@endif</p>
                </div>
                <span class="badge {{ in_array($t->status, ['resolved','closed']) ? 'badge--ok' : '' }}">{{ ucfirst($t->status) }}</span>
            </div>
        @empty
            <p class="muted">No tickets.</p>
        @endforelse
    </div>
@endsection
