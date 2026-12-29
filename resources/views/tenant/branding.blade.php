@extends('layouts.app')
@section('title', 'Theme & branding')

@section('content')
    <div class="card card--hero">
        <h1>Theme & branding</h1>
        <p class="muted">Choose how {{ $tenant->name }} looks to your staff and your guests. Save a draft to preview it live, then publish when you’re happy.</p>
    </div>

    @if ($locked)
        <div class="alert alert--info">🔒 Your branding is currently set by the platform administrator and can’t be changed here. Contact them to adjust it.</div>
    @endif

    <form method="POST" action="{{ route('branding.save') }}">
        @csrf
        <div class="card">
            <h2>Preset theme</h2>
            <p class="muted">A starting palette. You can fine-tune the colours below.</p>
            <div class="swatch-grid" style="margin-top:14px">
                @foreach ($presets as $key => $preset)
                    <label class="swatch">
                        <input type="radio" name="preset" value="{{ $key }}" data-preset
                               data-preset-primary="{{ $preset['primary'] }}" data-preset-accent="{{ $preset['accent'] }}"
                               @checked(($draft?->preset ?? $published->preset) === $key) @disabled($locked)>
                        <div class="swatch__bar">
                            <span style="flex:2;background:{{ $preset['primary'] }}"></span>
                            <span style="flex:1;background:{{ $preset['accent'] }}"></span>
                        </div>
                        <div class="swatch__name">{{ $preset['name'] }}</div>
                        <div class="swatch__desc">{{ $preset['description'] }}</div>
                    </label>
                @endforeach
            </div>
        </div>

        <div class="card">
            <h2>Brand details</h2>
            <div class="form-row" style="margin-top:8px">
                <div class="field">
                    <label for="primary">Primary colour</label>
                    <input type="text" id="primary" name="primary" data-brand-primary
                           value="{{ old('primary', $draft?->primary ?? $published->primary) }}" placeholder="#15315e" @disabled($locked)>
                    <div class="hint">Used for the sidebar, buttons and links. Hex like <span class="mono">#15315e</span>.</div>
                </div>
                <div class="field">
                    <label for="accent">Accent colour</label>
                    <input type="text" id="accent" name="accent" data-brand-accent
                           value="{{ old('accent', $draft?->accent ?? $published->accent) }}" placeholder="#e0a63c" @disabled($locked)>
                    <div class="hint">A highlight colour for badges and calls to action.</div>
                </div>
            </div>
            <div class="form-row">
                <div class="field">
                    <label for="font">Font</label>
                    <select id="font" name="font" @disabled($locked)>
                        @foreach ($fonts as $fkey => $stack)
                            <option value="{{ $fkey }}" @selected(($draft?->font ?? $published->font) === $fkey)>{{ ucfirst($fkey) }}</option>
                        @endforeach
                    </select>
                    <div class="hint">Amharic (Noto Sans Ethiopic) is always supported.</div>
                </div>
                <div class="field">
                    <label for="logo_url">Logo URL</label>
                    <input type="text" id="logo_url" name="logo_url"
                           value="{{ old('logo_url', $draft?->logoUrl ?? $published->logoUrl) }}" placeholder="https://… or /storage/…" @disabled($locked)>
                    <div class="hint">An https:// link or an uploaded asset path. Shown in the top bar.</div>
                </div>
            </div>
            @unless ($locked)
                <div class="btn-row" style="margin-top:8px">
                    <button type="submit">Save draft & preview</button>
                </div>
            @endunless
        </div>
    </form>

    @unless ($locked)
        <div class="card">
            <div class="row between">
                <div>
                    <h2>Publish</h2>
                    <p class="muted" style="margin:0">
                        @if ($draft)
                            You have an unpublished draft. Publishing makes it live for everyone — including your public site.
                        @else
                            No draft yet. Save a draft above first.
                        @endif
                    </p>
                </div>
                <form method="POST" action="{{ route('branding.publish') }}" data-confirm="Publish this branding to your live site?">
                    @csrf
                    <button type="submit" class="btn-accent" @disabled(! $draft)>Publish branding</button>
                </form>
            </div>
        </div>
    @endunless
@endsection
