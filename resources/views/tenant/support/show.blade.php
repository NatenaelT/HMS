@extends('layouts.app')
@section('title', $ticket->reference)

@section('content')
    <div class="page-head">
        <div><h1>{{ $ticket->subject }}</h1>
            <p class="muted">{{ $ticket->reference }} · <span class="badge">{{ ucfirst($ticket->status) }}</span> · {{ ucfirst($ticket->priority) }}</p></div>
        <a class="btn btn--sm" href="{{ route('support.index') }}">Back</a>
    </div>

    @if (session('status'))<div class="alert alert--ok">{{ session('status') }}</div>@endif
    @if ($errors->any())<div class="alert alert--warn">{{ $errors->first() }}</div>@endif

    <div class="card stack">
        <p>{{ $ticket->description }}</p>
        @foreach ($messages as $m)
            <div style="border-top:1px solid var(--line);padding:8px 0">
                <div class="muted" style="font-size:13px">{{ $m->author_type === 'platform' ? 'Betanor support' : 'You' }} · {{ $m->created_at->diffForHumans() }}</div>
                <div>{{ $m->body }}</div>
            </div>
        @endforeach
    </div>

    @if ($canManage && $ticket->status !== 'closed')
        <div class="card stack">
            <form method="POST" action="{{ route('support.reply', $ticket) }}" class="stack" style="gap:6px">
                @csrf<textarea name="body" rows="3" placeholder="Reply" required></textarea>
                <button class="btn btn--primary btn--sm" type="submit">Send reply</button>
            </form>
        </div>
    @endif

    @if ($canManage && in_array($ticket->status, ['resolved','closed']) && $ticket->satisfaction_rating === null)
        <div class="card stack">
            <h2>Rate this resolution</h2>
            <form method="POST" action="{{ route('support.rate', $ticket) }}" class="row" style="gap:6px">
                @csrf
                <select name="rating">@for ($i=5;$i>=1;$i--)<option value="{{ $i }}">{{ $i }} / 5</option>@endfor</select>
                <input type="text" name="comment" placeholder="Comment (optional)">
                <button class="btn btn--sm" type="submit">Submit</button>
            </form>
        </div>
    @elseif ($ticket->satisfaction_rating !== null)
        <div class="card"><p class="muted">You rated this {{ $ticket->satisfaction_rating }} / 5.</p></div>
    @endif
@endsection
