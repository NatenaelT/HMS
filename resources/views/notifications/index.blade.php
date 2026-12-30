@extends('layouts.app')
@section('title', 'Notifications')

@php
    $levelBadge = ['info' => 'badge--info', 'success' => 'badge--ok', 'warning' => 'badge--warn', 'security' => 'badge--err'];
@endphp

@section('content')
    <div class="page-head">
        <div>
            <h1>Notifications</h1>
            <p class="muted">{{ $unread }} unread</p>
        </div>
        @if ($unread > 0)
            <form method="POST" action="{{ route('notifications.readAll') }}">@csrf<button class="btn btn-ghost btn-sm"><x-icon name="check" size="15"/> Mark all read</button></form>
        @endif
    </div>

    @if (session('status'))<div class="alert alert--ok">{{ session('status') }}</div>@endif

    <div class="card stack">
        @forelse ($items as $n)
            <div class="notif {{ $n->isRead() ? '' : 'notif--unread' }}">
                <span class="badge {{ $levelBadge[$n->level] ?? 'badge--muted' }}">{{ ucfirst($n->level) }}</span>
                <div class="notif__body">
                    <strong>{{ $n->title }}</strong>
                    @if ($n->body)<div class="muted small">{{ $n->body }}</div>@endif
                    <div class="muted small">{{ $n->created_at?->diffForHumans() }}</div>
                </div>
                <div class="btn-row">
                    @if ($n->link)<a class="btn btn-ghost btn-sm" href="{{ $n->link }}">Open</a>@endif
                    @unless ($n->isRead())
                        <form method="POST" action="{{ route('notifications.read', $n->id) }}">@csrf<button class="btn btn-ghost btn-sm">Mark read</button></form>
                    @endunless
                </div>
            </div>
        @empty
            <p class="muted">You have no notifications yet.</p>
        @endforelse
    </div>

    @if ($canAnnounceTenant || $canAnnouncePlatform)
        <div class="card stack">
            <h2>Post an announcement</h2>
            <form method="POST" action="{{ route('notifications.announce') }}" class="stack">
                @csrf
                <input type="hidden" name="scope" value="{{ $canAnnounceTenant ? 'tenant' : 'platform' }}">
                <div class="field"><label for="title">Title</label><input type="text" id="title" name="title" required></div>
                <div class="field"><label for="body">Message</label><textarea id="body" name="body" rows="3"></textarea></div>
                <div class="btn-row">
                    <button class="btn btn-accent"><x-icon name="sparkle" size="15"/>
                        {{ $canAnnounceTenant ? 'Send to my team' : 'Send to platform staff' }}
                    </button>
                </div>
            </form>
        </div>
    @endif
@endsection
