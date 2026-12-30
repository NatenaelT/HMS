@extends('layouts.app')
@section('title', 'Platform · Website content')

@section('content')
    <div class="page-head">
        <div>
            <h1>Website content</h1>
            <p class="muted">The marketing pages on hospitality.betanor.et. Edit as a draft, then publish. Pricing is always drawn from your live plans, never typed here.</p>
        </div>
    </div>

    <x-help area="platform.cms" />

    @if (session('status'))<div class="alert alert--ok">{{ session('status') }}</div>@endif
    @if ($errors->any())<div class="alert alert--err">{{ $errors->first() }}</div>@endif

    <div class="card stack">
        <h2>Pages</h2>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Page</th><th>Locale</th><th>Status</th><th></th></tr></thead>
                <tbody>
                    @forelse ($pages as $page)
                        <tr>
                            <td><strong>{{ $page->title }}</strong><div class="muted small"><code>{{ $page->slug }}</code></div></td>
                            <td>{{ strtoupper($page->locale) }}</td>
                            <td>
                                @if ($page->isPublished())<span class="badge badge--ok">Published</span>@else<span class="badge badge--muted">Draft</span>@endif
                                @if ($page->hasUnpublishedChanges())<span class="badge badge--warn">Unpublished edits</span>@endif
                            </td>
                            <td class="num btn-row">
                                @if ($page->isPublished())
                                    <form method="POST" action="{{ route('platform.cms.unpublish', $page->id) }}">@csrf<button class="btn btn-ghost btn-sm">Unpublish</button></form>
                                    @if ($page->hasUnpublishedChanges())
                                        <form method="POST" action="{{ route('platform.cms.publish', $page->id) }}">@csrf<button class="btn btn-accent btn-sm">Publish changes</button></form>
                                        <form method="POST" action="{{ route('platform.cms.rollback', $page->id) }}">@csrf<button class="btn btn-ghost btn-sm">Revert</button></form>
                                    @endif
                                @else
                                    <form method="POST" action="{{ route('platform.cms.publish', $page->id) }}">@csrf<button class="btn btn-accent btn-sm">Publish</button></form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="muted">No pages yet. Create one below.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="card stack">
        <h2>Edit / create a page</h2>
        <form method="POST" action="{{ route('platform.cms.save') }}" class="stack">
            @csrf
            <div class="form-row">
                <div class="field">
                    <label for="slug">Page</label>
                    <select id="slug" name="slug">
                        @foreach ($pageTypes as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach
                    </select>
                </div>
                <div class="field">
                    <label for="locale">Language</label>
                    <select id="locale" name="locale">@foreach ($locales as $code => $label)<option value="{{ $code }}">{{ $label }}</option>@endforeach</select>
                </div>
            </div>
            <div class="field"><label for="title">Title</label><input type="text" id="title" name="title" required></div>
            <div class="field"><label for="body">Content</label><textarea id="body" name="body" rows="6"></textarea></div>
            <div class="field"><label for="meta_description">SEO description</label><input type="text" id="meta_description" name="meta_description" maxlength="300"></div>
            <div class="btn-row"><button class="btn btn-accent">Save draft</button></div>
        </form>
        <p class="hint">Saving creates or updates the draft for the chosen page + language. Publish it from the table above when it’s ready.</p>
    </div>
@endsection
