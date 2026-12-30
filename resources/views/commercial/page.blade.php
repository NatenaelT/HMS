@extends('layouts.app')
@section('title', ($page->title ?? $title).' · Betanor Hospitality')
@section('layout', 'bare')

@section('content')
@include('commercial.partials.nav')

<section class="cm-wrap">
    <header class="cm-hero">
        <h1>{{ $page->title ?? $title }}</h1>
        @if ($page->meta_description)<p class="muted cm-lede">{{ $page->meta_description }}</p>@endif
    </header>

    <article class="cm-prose">
        {{-- Authored by platform administrators via the platform CMS. --}}
        {!! $page->published_body !!}
    </article>
</section>

@include('commercial.partials.footer')
@include('commercial.partials.styles')
@endsection
