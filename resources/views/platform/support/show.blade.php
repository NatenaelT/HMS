@extends('layouts.app')
@section('title', $ticket->reference)

@section('content')
    <div class="page-head">
        <div><h1>{{ $ticket->subject }}</h1>
            <p class="muted">{{ $ticket->reference }} · {{ $ticket->tenant->name ?? '—' }} · <span class="badge">{{ ucfirst($ticket->status) }}</span> · {{ ucfirst($ticket->priority) }}</p></div>
        <a class="btn btn--sm" href="{{ route('platform.support') }}">Back</a>
    </div>

    @if (session('status'))<div class="alert alert--ok">{{ session('status') }}</div>@endif
    @if ($errors->any())<div class="alert alert--warn">{{ $errors->first() }}</div>@endif

    <div class="card stack">
        <p>{{ $ticket->description }}</p>
        <p class="muted" style="font-size:13px">
            From {{ $ticket->requester->name ?? 'unknown' }}
            @if ($ticket->sla_due_at) · SLA due {{ $ticket->sla_due_at->diffForHumans() }}@endif
            @if ($ticket->satisfaction_rating) · rated {{ $ticket->satisfaction_rating }}/5@endif
        </p>
        @foreach ($messages as $m)
            <div style="border-top:1px solid var(--line);padding:8px 0">
                <div class="muted" style="font-size:13px">
                    {{ $m->author_type === 'platform' ? ($m->author->name ?? 'Support') : 'Customer' }}
                    · {{ $m->created_at->diffForHumans() }}
                    @if ($m->is_internal) · <span class="badge badge--warn">internal note</span>@endif
                </div>
                <div>{{ $m->body }}</div>
            </div>
        @endforeach
    </div>

    @if ($canManage && $ticket->status !== 'closed')
        <div class="card stack">
            <form method="POST" action="{{ route('platform.support.reply', $ticket->id) }}" class="stack" style="gap:6px">
                @csrf
                <textarea name="body" rows="3" placeholder="Reply to the customer, or leave an internal note" required></textarea>
                <label class="row" style="gap:6px"><input type="checkbox" name="internal" value="1"> Internal note (not shown to the tenant)</label>
                <button class="btn btn--primary btn--sm" type="submit">Post</button>
            </form>
            <div class="row" style="gap:6px">
                <form method="POST" action="{{ route('platform.support.assign', $ticket->id) }}">@csrf<button class="btn btn--sm" type="submit">Assign to me</button></form>
                <form method="POST" action="{{ route('platform.support.resolve', $ticket->id) }}">@csrf<button class="btn btn--sm" type="submit">Resolve</button></form>
                <form method="POST" action="{{ route('platform.support.close', $ticket->id) }}">@csrf<button class="btn btn--sm" type="submit">Close</button></form>
            </div>
        </div>
    @endif
@endsection
