@props(['area'])
@php
    $guide = app(\App\Domain\Support\HelpGuide::class);
    $help = $guide->for($area, auth()->user());
@endphp
@if ($help)
    {{-- Opt-in help: hidden until the user taps the Help control in the topbar (HLP-UX). --}}
    <details class="help" data-help hidden>
        <summary class="help__summary">
            <span class="help__icon"><x-icon name="help" size="18"/></span>
            <span class="help__title">{{ $help['title'] }}</span>
            <span class="badge badge--info help__role">{{ \App\Domain\Support\HelpGuide::roleLabel($help['role']) }}</span>
            <span class="help__chev" aria-hidden="true"><x-icon name="arrow-right" size="16"/></span>
        </summary>
        <div class="help__body">
            <ul class="help__tips">
                @foreach ($help['tips'] as $tip)
                    <li>{!! $tip !!}</li>
                @endforeach
            </ul>
            <p class="help__support"><x-icon name="sparkle" size="14"/> {{ $help['support'] }}</p>
        </div>
    </details>
@endif
