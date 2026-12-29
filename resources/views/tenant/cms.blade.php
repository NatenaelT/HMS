@extends('layouts.app')
@section('title', 'Website content — '.$tenant->name)
@section('content')
    <div class="card">
        <h1>Public site content</h1>
        <p class="muted">{{ $tenant->name }} · edit the blocks shown on your public booking site. Only published blocks appear publicly.</p>
        @if (session('status'))<p class="pill">{{ session('status') }}</p>@endif
        @foreach ($errors->all() as $error)<p class="pill" style="background:#fde8e8;color:#9b1c1c">{{ $error }}</p>@endforeach
    </div>

    <div class="card">
        <h2>Blocks</h2>
        <table>
            <tr><th>Slug</th><th>Locale</th><th>Title</th><th>Status</th><th></th></tr>
            @forelse ($pages as $page)
                <tr>
                    <td>{{ $page->slug }}</td>
                    <td>{{ $page->locale }}</td>
                    <td>{{ $page->title ?? '—' }}</td>
                    <td><span class="pill">{{ $page->status }}</span></td>
                    <td>
                        @if ($page->status === 'published')
                            <form class="inline" method="POST" action="{{ route('cms.unpublish', $page) }}">@csrf<button class="btn-ghost" type="submit">Unpublish</button></form>
                        @else
                            <form class="inline" method="POST" action="{{ route('cms.publish', $page) }}">@csrf<button type="submit">Publish</button></form>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="5" class="muted">No content blocks yet.</td></tr>
            @endforelse
        </table>
    </div>

    <div class="card">
        <h2>Add / update a block</h2>
        <p class="muted">Common slugs: <code>home</code> (hero) and <code>about</code>. Saving stores a draft; publish to make it live.</p>
        <form method="POST" action="{{ route('cms.save') }}">@csrf
            <p><input name="slug" placeholder="slug e.g. home" required>
            <select name="locale">@foreach ($locales as $loc)<option value="{{ $loc }}">{{ $loc }}</option>@endforeach</select></p>
            <p><input name="title" placeholder="Title" style="width:60%"></p>
            <p><textarea name="body" placeholder="Body text" rows="4" style="width:60%"></textarea></p>
            <button type="submit">Save draft</button>
        </form>
    </div>
@endsection
