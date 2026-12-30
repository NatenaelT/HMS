@extends('layouts.app')
@section('title', $module->exists ? 'Platform · Edit module' : 'Platform · Register module')

@php
    $action = $module->exists ? route('platform.modules.update', $module) : route('platform.modules.store');
    $permValue = old('permissions', $module->exists ? implode(', ', $module->permissions ?? []) : 'view, create, update, delete, export, configure');
    $addonValue = old('addon_price', $module->addon_price_minor !== null ? number_format($module->addon_price_minor / 100, 2, '.', '') : '');
@endphp

@section('content')
    <div class="page-head">
        <div>
            <a class="back-link" href="{{ route('platform.modules') }}"><x-icon name="arrow-left" size="15"/> Module registry</a>
            <h1>{{ $module->exists ? 'Edit module' : 'Register module' }}</h1>
            <p class="muted">A module links to an entitlement flag to become sellable; roadmap modules are catalogued without one.</p>
        </div>
    </div>

    <form method="POST" action="{{ $action }}" class="grid grid--2" style="align-items:start">
        @csrf
        @if ($module->exists)@method('PUT')@endif

        <div class="card stack">
            <h2><x-icon name="registry" size="18"/> Identity</h2>
            <div class="field">
                <label for="code">Module code</label>
                <input type="text" id="code" name="code" value="{{ old('code', $module->code) }}" required pattern="[a-z][a-z0-9_]*" placeholder="spa_wellness" @if($module->exists) @endif>
                <div class="hint">Lowercase, snake_case. Permanent identifier used by entitlements.</div>
                @error('code')<div class="hint" style="color:var(--err-fg)">{{ $message }}</div>@enderror
            </div>
            <div class="field">
                <label for="name_en">Name (English)</label>
                <input type="text" id="name_en" name="name_en" value="{{ old('name_en', $module->name_en) }}" required>
                @error('name_en')<div class="hint" style="color:var(--err-fg)">{{ $message }}</div>@enderror
            </div>
            <div class="field">
                <label for="name_am">Name (Amharic)</label>
                <input type="text" id="name_am" name="name_am" value="{{ old('name_am', $module->name_am) }}" dir="auto" required>
                @error('name_am')<div class="hint" style="color:var(--err-fg)">{{ $message }}</div>@enderror
            </div>
            <div class="field">
                <label for="category">Category</label>
                <select id="category" name="category" required>
                    @foreach ($categories as $key => $label)
                        <option value="{{ $key }}" @selected(old('category', $module->category) === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="field">
                <label for="description">Description <span class="muted">(optional)</span></label>
                <textarea id="description" name="description" rows="3">{{ old('description', $module->description) }}</textarea>
            </div>
            <div class="form-row">
                <div class="field">
                    <label for="icon">Icon <span class="muted">(optional)</span></label>
                    <input type="text" id="icon" name="icon" value="{{ old('icon', $module->icon) }}" placeholder="building-office">
                </div>
                <div class="field">
                    <label for="menu_position">Menu position</label>
                    <input type="number" id="menu_position" name="menu_position" value="{{ old('menu_position', $module->menu_position) }}" min="0" max="9999">
                </div>
                <div class="field">
                    <label for="version">Version</label>
                    <input type="text" id="version" name="version" value="{{ old('version', $module->version) }}" required>
                </div>
            </div>
        </div>

        <div class="stack">
            <div class="card stack">
                <h2><x-icon name="health" size="18"/> Lifecycle</h2>
                <div class="field">
                    <label for="release_status">Release status</label>
                    <select id="release_status" name="release_status" required>
                        @foreach ($releaseStatuses as $key => $label)
                            <option value="{{ $key }}" @selected(old('release_status', $module->release_status) === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="field">
                    <label for="implementation_status">Implementation status</label>
                    <select id="implementation_status" name="implementation_status" required>
                        @foreach ($implementationStatuses as $key => $label)
                            <option value="{{ $key }}" @selected(old('implementation_status', $module->implementation_status) === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="field">
                    <label for="availability_status">Commercial availability</label>
                    <select id="availability_status" name="availability_status" required>
                        <option value="available" @selected(old('availability_status', $module->availability_status) === 'available')>Available</option>
                        <option value="unavailable" @selected(old('availability_status', $module->availability_status) === 'unavailable')>Unavailable</option>
                    </select>
                    <div class="hint">A module is only sellable when it is Available, Implemented and linked to an entitlement flag.</div>
                </div>
            </div>

            <div class="card stack">
                <h2><x-icon name="plans" size="18"/> Entitlement &amp; pricing</h2>
                <div class="field">
                    <label for="feature_key">Entitlement flag <span class="muted">(optional)</span></label>
                    <select id="feature_key" name="feature_key">
                        <option value="">— Roadmap (not sellable) —</option>
                        @foreach ($features as $feature)
                            <option value="{{ $feature->key }}" @selected(old('feature_key', $module->feature_key) === $feature->key)>{{ $feature->name }} ({{ $feature->key }})</option>
                        @endforeach
                    </select>
                    <div class="hint">The feature a package grants to unlock this module. Decouples registration from subscription code.</div>
                </div>
                <div class="form-row">
                    <div class="field">
                        <label for="addon_price">Optional add-on price</label>
                        <input type="number" id="addon_price" name="addon_price" value="{{ $addonValue }}" min="0" step="0.01" placeholder="0.00">
                        <div class="hint">Leave blank if not sold as an add-on.</div>
                    </div>
                    <div class="field">
                        <label for="currency">Currency</label>
                        <input type="text" id="currency" name="currency" value="{{ old('currency', $module->currency) }}" maxlength="3" style="text-transform:uppercase">
                    </div>
                </div>
                <div class="field">
                    <label for="permissions">Available permissions</label>
                    <input type="text" id="permissions" name="permissions" value="{{ $permValue }}" placeholder="view, create, update, delete">
                    <div class="hint">Comma-separated action keys available to this module.</div>
                </div>
            </div>

            <div class="card stack">
                <h2><x-icon name="registry" size="18"/> Dependencies</h2>
                <p class="muted small">Modules that must be entitled for this one to function.</p>
                <div class="check-grid">
                    @forelse ($allModules as $candidate)
                        <label class="check"><input type="checkbox" name="dependencies[]" value="{{ $candidate->id }}" @checked(in_array($candidate->id, old('dependencies', $selectedDependencies), true))> {{ $candidate->name_en }} <code class="muted">{{ $candidate->code }}</code></label>
                    @empty
                        <p class="muted small">No other modules registered yet.</p>
                    @endforelse
                </div>
            </div>

            <div class="btn-row">
                <button type="submit" class="btn btn-accent"><x-icon name="check" size="16"/> {{ $module->exists ? 'Save changes' : 'Register module' }}</button>
                <a class="btn btn-ghost" href="{{ route('platform.modules') }}">Cancel</a>
            </div>
        </div>
    </form>
@endsection
