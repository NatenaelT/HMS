@extends('layouts.app')
@section('title', 'Website builder')

@section('content')
    <div class="card card--hero">
        <h1>Website builder</h1>
        <p class="muted">Build {{ $tenant->name }}’s public pages from reusable sections. Edit as a draft, then publish. Booking and ordering sections only go live once the matching module is on your plan.</p>
    </div>

    @if (session('status'))<div class="alert alert--ok">{{ session('status') }}</div>@endif
    @if ($errors->any())<div class="alert alert--err">{{ $errors->first() }}</div>@endif

    <div class="card stack">
        <h2>Your pages</h2>
        <div class="table-wrap">
            <table>
                <thead><tr><th>Page</th><th>Type</th><th>Locale</th><th>Status</th><th></th></tr></thead>
                <tbody>
                    @forelse ($pages as $page)
                        <tr>
                            <td><strong>{{ $page->title }}</strong><div class="muted small"><code>/{{ $page->slug }}</code></div></td>
                            <td class="small">{{ $pageTypes[$page->page_type] ?? $page->page_type }}</td>
                            <td>{{ strtoupper($page->locale) }}</td>
                            <td>@if ($page->isPublished())<span class="badge badge--ok">Published</span>@else<span class="badge badge--muted">Draft</span>@endif</td>
                            <td class="num"><a class="btn btn-ghost btn-sm" href="{{ route('website.show', $page->id) }}">Edit</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="muted">No pages yet. Create your first below.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="card stack">
        <h2>New page</h2>
        <form method="POST" action="{{ route('website.store') }}" class="form-row">
            @csrf
            <div class="field">
                <label for="page_type">Type</label>
                <select id="page_type" name="page_type">@foreach ($pageTypes as $key => $label)<option value="{{ $key }}">{{ $label }}</option>@endforeach</select>
            </div>
            <div class="field"><label for="title">Title</label><input type="text" id="title" name="title" required></div>
            <div class="field">
                <label for="locale">Language</label>
                <select id="locale" name="locale"><option value="en">English</option><option value="am">አማርኛ</option></select>
            </div>
            <div class="btn-row"><button class="btn btn-accent"><x-icon name="plus" size="16"/> Create page</button></div>
        </form>
    </div>
@endsection
