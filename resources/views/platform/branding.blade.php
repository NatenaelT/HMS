@extends('layouts.app')
@section('title', 'Branding · '.$tenant->name)

@section('content')
    <div class="card card--hero">
        <h1>Branding policy — {{ $tenant->name }}</h1>
        <p class="muted">Control which preset themes this tenant may use, and optionally set an override that locks their look.</p>
        <p><a href="{{ route('platform.tenants') }}">← Back to tenants</a></p>
    </div>

    <form method="POST" action="{{ route('platform.branding.update', $tenant) }}">
        @csrf
        <div class="card">
            <h2>Available preset themes</h2>
            <p class="muted">Tick the themes this tenant can choose from. Leave all ticked to allow every theme.</p>
            <div class="swatch-grid" style="margin-top:12px">
                @foreach ($presets as $key => $preset)
                    <label class="swatch">
                        <input type="checkbox" name="allowed_presets[]" value="{{ $key }}" @checked(in_array($key, $allowed, true))>
                        <div class="swatch__bar">
                            <span style="flex:2;background:{{ $preset['primary'] }}"></span>
                            <span style="flex:1;background:{{ $preset['accent'] }}"></span>
                        </div>
                        <div class="swatch__name">{{ $preset['name'] }}</div>
                    </label>
                @endforeach
            </div>
        </div>

        <div class="card">
            <h2>Override & lock</h2>
            <label class="row" style="gap:8px;font-weight:600">
                <input type="checkbox" name="override_enabled" value="1" style="width:auto;min-height:auto" @checked($override !== null)>
                Force a branding override (the tenant cannot change their look)
            </label>
            <div class="form-row" style="margin-top:14px">
                <div class="field">
                    <label for="preset">Override preset</label>
                    <select id="preset" name="preset">
                        @foreach ($presets as $key => $preset)
                            <option value="{{ $key }}" @selected(($override['preset'] ?? '') === $key)>{{ $preset['name'] }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="field">
                    <label for="primary">Primary</label>
                    <input type="text" id="primary" name="primary" value="{{ $override['primary'] ?? '' }}" placeholder="#15315e">
                </div>
                <div class="field">
                    <label for="accent">Accent</label>
                    <input type="text" id="accent" name="accent" value="{{ $override['accent'] ?? '' }}" placeholder="#e0a63c">
                </div>
            </div>
            <div class="form-row">
                <div class="field">
                    <label for="logo_url">Logo URL</label>
                    <input type="text" id="logo_url" name="logo_url" value="{{ $override['logo_url'] ?? '' }}" placeholder="https://…">
                </div>
                <div class="field">
                    <label for="font">Font</label>
                    <select id="font" name="font">
                        @foreach ($fonts as $fkey => $stack)
                            <option value="{{ $fkey }}" @selected(($override['font'] ?? '') === $fkey)>{{ ucfirst($fkey) }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div class="btn-row" style="margin-top:8px">
                <button type="submit">Save policy</button>
            </div>
        </div>
    </form>
@endsection
