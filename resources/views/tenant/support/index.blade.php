@extends('layouts.app')
@section('title', 'Support')

@section('content')
    <div class="page-head"><div><h1>Support</h1><p class="muted">Raise a ticket with Betanor support and track its progress.</p></div></div>

    @if (session('status'))<div class="alert alert--ok">{{ session('status') }}</div>@endif
    @if ($errors->any())<div class="alert alert--warn">{{ $errors->first() }}</div>@endif

    @if ($canManage)
        <div class="card stack">
            <h2>New ticket</h2>
            <form method="POST" action="{{ route('support.store') }}" class="stack" style="gap:6px;max-width:560px">
                @csrf
                <input type="text" name="subject" placeholder="Subject" required>
                <div class="row" style="gap:6px">
                    <select name="category">@foreach ($categories as $c)<option value="{{ $c }}">{{ ucfirst($c) }}</option>@endforeach</select>
                    <select name="priority">@foreach ($priorities as $p)<option value="{{ $p }}" @if($p==='normal') selected @endif>{{ ucfirst($p) }}</option>@endforeach</select>
                </div>
                <textarea name="description" rows="4" placeholder="Describe the issue" required></textarea>
                <button class="btn btn--primary btn--sm" type="submit">Open ticket</button>
            </form>
        </div>
    @endif

    <div class="card stack">
        <h2>Your tickets</h2>
        @forelse ($tickets as $t)
            <div class="row between" style="border-bottom:1px solid var(--line);padding:8px 0">
                <div>
                    <a href="{{ route('support.show', $t) }}" style="font-weight:600">{{ $t->reference }} · {{ $t->subject }}</a>
                    <p class="muted" style="margin:4px 0 0">{{ ucfirst($t->priority) }} · {{ ucfirst($t->category) }}
                        @if ($t->slaBreached()) · <span class="badge badge--warn">SLA overdue</span>@endif</p>
                </div>
                <span class="badge {{ in_array($t->status, ['resolved','closed']) ? 'badge--ok' : '' }}">{{ ucfirst($t->status) }}</span>
            </div>
        @empty
            <p class="muted">No tickets yet.</p>
        @endforelse
    </div>
@endsection
