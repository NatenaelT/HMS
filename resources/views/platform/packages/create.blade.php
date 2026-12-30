@extends('layouts.app')
@section('title', 'Platform · New package')

@section('content')
    <div class="page-head">
        <div>
            <a class="back-link" href="{{ route('platform.packages') }}"><x-icon name="arrow-left" size="15"/> Packages</a>
            <h1>New package</h1>
            <p class="muted">Creates the package and its first draft version. Publish it when you're ready to sell.</p>
        </div>
    </div>

    <form method="POST" action="{{ route('platform.packages.store') }}" class="stack">
        @csrf

        <div class="card stack">
            <h2><x-icon name="plans" size="18"/> Package</h2>
            <div class="form-row">
                <div class="field">
                    <label for="name">Name</label>
                    <input type="text" id="name" name="name" value="{{ old('name') }}" required placeholder="Hotel Pro">
                    @error('name')<div class="hint" style="color:var(--err-fg)">{{ $message }}</div>@enderror
                </div>
                <div class="field">
                    <label for="key">Key</label>
                    <input type="text" id="key" name="key" value="{{ old('key') }}" required pattern="[a-z][a-z0-9_]*" placeholder="hotel_pro">
                    <div class="hint">Lowercase snake_case, permanent.</div>
                    @error('key')<div class="hint" style="color:var(--err-fg)">{{ $message }}</div>@enderror
                </div>
                <div class="field">
                    <label for="sort_order">Sort order</label>
                    <input type="number" id="sort_order" name="sort_order" value="{{ old('sort_order', 0) }}" min="0" max="9999">
                </div>
            </div>
            <div class="field">
                <label for="description">Description <span class="muted">(optional)</span></label>
                <textarea id="description" name="description" rows="2">{{ old('description') }}</textarea>
            </div>
            <div class="field">
                <label>Target business types</label>
                <div class="check-grid">
                    @foreach ($businessTypes as $key => $label)
                        <label class="check"><input type="checkbox" name="target_business_types[]" value="{{ $key }}" @checked(in_array($key, old('target_business_types', []), true))> {{ $label }}</label>
                    @endforeach
                </div>
            </div>
        </div>

        @include('platform.packages._version_fields', ['version' => null])

        <div class="btn-row">
            <button type="submit" class="btn btn-accent"><x-icon name="check" size="16"/> Create package</button>
            <a class="btn btn-ghost" href="{{ route('platform.packages') }}">Cancel</a>
        </div>
    </form>
@endsection
