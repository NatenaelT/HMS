@extends('layouts.app')
@section('title', 'Translations · Betanor Hospitality')

@section('content')
    <div class="card">
        <h1>Translation editor</h1>
        <p class="muted">{{ $tenant->name }} — editing <strong>{{ strtoupper($locale) }}</strong></p>

        <form method="GET" action="{{ route('translations.index') }}" style="display:flex; gap:10px; max-width:320px; margin-top:10px;">
            <select name="locale" onchange="this.form.submit()">
                @foreach ($locales as $loc)
                    <option value="{{ $loc }}" @selected($loc === $locale)>{{ strtoupper($loc) }}</option>
                @endforeach
            </select>
            <noscript><button type="submit">Switch</button></noscript>
        </form>

        <div style="margin-top:14px;">
            @if ($draft)
                <span class="pill">Open draft v{{ $draft->version }}</span>
                <form class="inline" method="POST" action="{{ route('translations.publish', $draft) }}">
                    @csrf <button type="submit">Publish draft v{{ $draft->version }}</button>
                </form>
            @else
                <form class="inline" method="POST" action="{{ route('translations.draft') }}">
                    @csrf <input type="hidden" name="locale" value="{{ $locale }}">
                    <button type="submit">Start a draft</button>
                </form>
            @endif
        </div>
    </div>

    <div class="card">
        <h2>Strings</h2>
        <table>
            <thead><tr><th>Key</th><th>Module</th><th>Effective ({{ strtoupper($locale) }})</th><th>Edit draft</th></tr></thead>
            <tbody>
            @foreach ($keys as $k)
                <tr>
                    <td><code>{{ $k->key }}</code>@if($k->is_protected) <span class="pill">protected</span>@endif</td>
                    <td class="muted">{{ $k->module }}</td>
                    <td>{{ $effective[$k->key] ?? '—' }}</td>
                    <td>
                        @if ($draft && ! $k->is_protected)
                            <form method="POST" action="{{ route('translations.entry', $draft) }}" style="display:flex; gap:6px;">
                                @csrf
                                <input type="hidden" name="key" value="{{ $k->key }}">
                                <input type="text" name="value" value="{{ $effective[$k->key] ?? '' }}">
                                <button class="btn-ghost" type="submit">Save</button>
                            </form>
                        @else
                            <span class="muted">—</span>
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>

    <div class="card">
        <h2>Version history</h2>
        <table>
            <thead><tr><th>Version</th><th>State</th><th>Published</th><th>Action</th></tr></thead>
            <tbody>
            @forelse ($versions as $v)
                <tr>
                    <td>v{{ $v->version }}</td>
                    <td><span class="pill">{{ $v->state }}</span></td>
                    <td class="muted">{{ $v->published_at?->toDayDateTimeString() ?? '—' }}</td>
                    <td>
                        @if ($v->state !== 'draft')
                            <form method="POST" action="{{ route('translations.rollback') }}">
                                @csrf
                                <input type="hidden" name="locale" value="{{ $locale }}">
                                <input type="hidden" name="version" value="{{ $v->version }}">
                                <button class="btn-ghost" type="submit">Roll back to v{{ $v->version }}</button>
                            </form>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="4" class="muted">No versions yet — start a draft and publish.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
@endsection
