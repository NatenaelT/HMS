@extends('layouts.app')
@section('title', 'Platform · Edit package version')

@section('content')
    <div class="page-head">
        <div>
            <a class="back-link" href="{{ route('platform.packages.show', $plan) }}"><x-icon name="arrow-left" size="15"/> {{ $plan->name }}</a>
            <h1>Edit draft v{{ $version->version }}</h1>
            <p class="muted">Changes apply only to this draft. Existing subscribers keep their current version until you publish.</p>
        </div>
    </div>

    <form method="POST" action="{{ route('platform.packages.version.update', [$plan, $version]) }}" class="stack">
        @csrf
        @method('PUT')

        @include('platform.packages._version_fields')

        <div class="btn-row">
            <button type="submit" class="btn btn-accent"><x-icon name="check" size="16"/> Save draft</button>
            <a class="btn btn-ghost" href="{{ route('platform.packages.show', $plan) }}">Cancel</a>
        </div>
    </form>
@endsection
