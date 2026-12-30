@extends('layouts.app')
@section('title', 'Getting started')

@php $p = $progress; @endphp

@section('content')
    <div class="card card--hero">
        <h1>Getting started</h1>
        <p class="muted">A few steps to get {{ $tenant->name }} fully set up. You can do these in any order and finish later — we tick them off automatically as you go.</p>
    </div>

    @if (session('status'))<div class="alert alert--ok">{{ session('status') }}</div>@endif

    <div class="card stack">
        <div class="onboard-head">
            <strong>{{ $p['done'] }} of {{ $p['total'] }} done</strong>
            @if ($p['complete'])<span class="badge badge--ok">All set 🎉</span>@endif
        </div>
        <div class="progress"><div class="progress__bar" style="width:{{ $p['percent'] }}%"></div></div>

        <ol class="onboard-list">
            @foreach ($p['steps'] as $step)
                <li class="onboard-step {{ $step['done'] ? 'is-done' : '' }}">
                    <span class="onboard-step__mark">@if ($step['done'])<x-icon name="check" size="16"/>@else{{ $loop->iteration }}@endif</span>
                    <div class="onboard-step__body">
                        <strong>{{ $step['title'] }}</strong>
                        <div class="muted small">{{ $step['hint'] }}
                            @if ($step['skipped'])· <span class="muted">skipped</span>@endif
                        </div>
                    </div>
                    <div class="btn-row">
                        <a class="btn btn-sm {{ $step['done'] ? 'btn-ghost' : 'btn-accent' }}" href="{{ route($step['route']) }}">{{ $step['done'] ? 'Review' : 'Set up' }}</a>
                        @unless ($step['auto'])
                            @if ($step['source'] === 'manual')
                                <form method="POST" action="{{ route('onboarding.step') }}">@csrf<input type="hidden" name="key" value="{{ $step['key'] }}"><input type="hidden" name="state" value="reset"><button class="btn btn-ghost btn-sm">Undo</button></form>
                            @else
                                <form method="POST" action="{{ route('onboarding.step') }}">@csrf<input type="hidden" name="key" value="{{ $step['key'] }}"><input type="hidden" name="state" value="done"><button class="btn btn-ghost btn-sm">Mark done</button></form>
                            @endif
                        @endunless
                    </div>
                </li>
            @endforeach
        </ol>

        <div class="btn-row">
            <form method="POST" action="{{ route('onboarding.dismiss') }}">@csrf<button class="btn btn-ghost btn-sm">Hide this for now</button></form>
        </div>
    </div>
@endsection
