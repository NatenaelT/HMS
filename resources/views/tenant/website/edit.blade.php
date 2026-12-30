@extends('layouts.app')
@section('title', 'Edit page')

@section('content')
    <div class="page-head">
        <div>
            <h1>{{ $page->title }}</h1>
            <p class="muted"><code>/{{ $page->slug }}</code> · {{ strtoupper($page->locale) }} ·
                @if ($page->isPublished())<span class="badge badge--ok">Published</span>@else<span class="badge badge--muted">Draft</span>@endif
            </p>
        </div>
        <a class="btn btn-ghost btn-sm" href="{{ route('website.index') }}"><x-icon name="arrow-left" size="14"/> All pages</a>
    </div>

    @if (session('status'))<div class="alert alert--ok">{{ session('status') }}</div>@endif
    @if ($errors->any())<div class="alert alert--err">{{ $errors->first() }}</div>@endif

    {{-- Page-level actions --}}
    <div class="card btn-row">
        <form method="POST" action="{{ route('website.publish', $page->id) }}">@csrf<button class="btn btn-accent btn-sm">Publish</button></form>
        @if ($page->isPublished())
            <form method="POST" action="{{ route('website.unpublish', $page->id) }}">@csrf<button class="btn btn-ghost btn-sm">Unpublish</button></form>
            <form method="POST" action="{{ route('website.rollback', $page->id) }}">@csrf<button class="btn btn-ghost btn-sm">Revert to published</button></form>
        @endif
        <form method="POST" action="{{ route('website.duplicate', $page->id) }}">@csrf<button class="btn btn-ghost btn-sm">Duplicate</button></form>
        <form method="POST" action="{{ route('website.archive', $page->id) }}" onsubmit="return confirm('Archive this page?')">@csrf<button class="btn btn-ghost btn-sm">Archive</button></form>
    </div>

    {{-- Sections --}}
    <div class="card stack">
        <h2>Sections</h2>
        @forelse ($sections as $section)
            <div class="nested">
                <div class="row between">
                    <div>
                        <span class="badge badge--muted">{{ $sectionTypes[$section['type']] ?? $section['type'] }}</span>
                        @if (! $section['available'])<span class="badge badge--warn">Needs the {{ $section['requires'] }} module — hidden until enabled</span>@endif
                        <strong style="margin-left:8px">{{ $section['heading'] ?? '—' }}</strong>
                    </div>
                    <div class="btn-row">
                        <form method="POST" action="{{ route('website.sections.move', $page->id) }}">@csrf<input type="hidden" name="index" value="{{ $section['index'] }}"><input type="hidden" name="direction" value="up"><button class="btn btn-ghost btn-sm" @disabled($loop->first)>↑</button></form>
                        <form method="POST" action="{{ route('website.sections.move', $page->id) }}">@csrf<input type="hidden" name="index" value="{{ $section['index'] }}"><input type="hidden" name="direction" value="down"><button class="btn btn-ghost btn-sm" @disabled($loop->last)>↓</button></form>
                        <form method="POST" action="{{ route('website.sections.remove', $page->id) }}">@csrf<input type="hidden" name="index" value="{{ $section['index'] }}"><button class="btn btn-ghost btn-sm">Remove</button></form>
                    </div>
                </div>
                @if (! empty($section['body']))<p class="muted small" style="margin:8px 0 0">{{ Str::limit($section['body'], 160) }}</p>@endif
            </div>
        @empty
            <p class="muted">No sections yet. Add one below.</p>
        @endforelse
    </div>

    {{-- Add a section --}}
    <div class="card stack">
        <h2>Add a section</h2>
        <form method="POST" action="{{ route('website.sections.add', $page->id) }}" class="stack">
            @csrf
            <div class="form-row">
                <div class="field">
                    <label for="type">Section type</label>
                    <select id="type" name="type">@foreach ($sectionTypes as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select>
                </div>
                <div class="field"><label for="heading">Heading</label><input type="text" id="heading" name="heading"></div>
            </div>
            <div class="field"><label for="body">Content</label><textarea id="body" name="body" rows="3"></textarea></div>
            <div class="btn-row"><button class="btn btn-accent"><x-icon name="plus" size="15"/> Add section</button></div>
        </form>
    </div>
@endsection
