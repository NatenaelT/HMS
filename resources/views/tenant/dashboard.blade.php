@extends('layouts.app')
@section('title', 'Dashboard')

@php
    $sub = $data['subscription']; $counts = $data['counts']; $cap = $data['capacity'];
    $mods = $data['modules']; $onb = $data['onboarding']; $activity = $data['activity'];
    $capBadge = ['ok' => 'badge--ok', 'warning' => 'badge--warn', 'full' => 'badge--err'];
@endphp

@section('content')
    <div class="card card--hero">
        <h1>{{ $tenant->name }}</h1>
        <p class="muted">Your business at a glance — subscription, capacity and what needs attention.</p>
    </div>

    @unless ($onb['complete'])
        <div class="alert alert--info">
            Setup is {{ $onb['percent'] }}% complete ({{ $onb['done'] }}/{{ $onb['total'] }} steps).
            <a href="{{ route('onboarding.index') }}">Continue getting started →</a>
        </div>
    @endunless

    <div class="grid grid--3">
        <div class="card stat">
            <span class="stat__label">Subscription</span>
            <span class="stat__value">{{ $sub['plan'] ?? 'No plan' }}</span>
            <span class="muted small">{{ ucfirst($sub['state']) }}@if(!is_null($sub['days_remaining'])) · {{ $sub['days_remaining'] }} days left @endif</span>
        </div>
        <div class="card stat"><span class="stat__label">Team</span><span class="stat__value">{{ $counts['staff'] }}</span><span class="muted small">active members</span></div>
        <div class="card stat"><span class="stat__label">Modules active</span><span class="stat__value">{{ $mods['active'] }}</span><span class="muted small">{{ $mods['available'] }} available to add</span></div>
    </div>

    <div class="grid grid--3">
        <div class="card stat"><span class="stat__label">Properties</span><span class="stat__value">{{ $counts['properties'] }}</span></div>
        <div class="card stat"><span class="stat__label">Outlets</span><span class="stat__value">{{ $counts['outlets'] }}</span></div>
        <div class="card stat"><span class="stat__label">Departments</span><span class="stat__value">{{ $counts['departments'] }}</span></div>
    </div>

    @if (count($cap))
        <div class="card stack">
            <h2>Capacity</h2>
            @foreach ($cap as $row)
                <div class="cap-row">
                    <div class="cap-row__head">
                        <strong>{{ $row['label'] }}</strong>
                        <span class="badge {{ $capBadge[$row['status']] ?? 'badge--muted' }}">{{ $row['usage'] }} / {{ $row['limit'] ?? '∞' }}</span>
                    </div>
                    <div class="progress"><div class="progress__bar" style="width:{{ $row['percent'] }}%"></div></div>
                    @if ($row['status'] !== 'ok')
                        <div class="muted small">Approaching your limit — <a href="{{ route('modules.index') }}">see upgrade options</a>.</div>
                    @endif
                </div>
            @endforeach
        </div>
    @endif

    <div class="card stack">
        <h2>Recent activity</h2>
        @forelse ($activity as $event)
            <div class="list-row">
                <span>{{ $event->action }}</span>
                <span class="muted small">{{ $event->actor?->name ?? 'System' }} · {{ $event->occurred_at?->diffForHumans() }}</span>
            </div>
        @empty
            <p class="muted">No activity recorded yet.</p>
        @endforelse
    </div>
@endsection
