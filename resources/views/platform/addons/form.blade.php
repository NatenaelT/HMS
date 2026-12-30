@extends('layouts.app')
@section('title', $addon->exists ? 'Platform · Edit add-on' : 'Platform · New add-on')

@php
    $action = $addon->exists ? route('platform.addons.update', $addon) : route('platform.addons.store');
    $priceVal = old('price', $addon->exists ? number_format($addon->price_minor / 100, 2, '.', '') : '');
@endphp

@section('content')
    <div class="page-head">
        <div>
            <a class="back-link" href="{{ route('platform.addons') }}"><x-icon name="arrow-left" size="15"/> Add-ons</a>
            <h1>{{ $addon->exists ? 'Edit add-on' : 'New add-on' }}</h1>
        </div>
    </div>

    <form method="POST" action="{{ $action }}" class="grid grid--2" style="align-items:start">
        @csrf
        @if ($addon->exists)@method('PUT')@endif

        <div class="card stack">
            <h2><x-icon name="sparkle" size="18"/> Details</h2>
            <div class="form-row">
                <div class="field">
                    <label for="name">Name</label>
                    <input type="text" id="name" name="name" value="{{ old('name', $addon->name) }}" required>
                    @error('name')<div class="hint" style="color:var(--err-fg)">{{ $message }}</div>@enderror
                </div>
                <div class="field">
                    <label for="code">Code</label>
                    <input type="text" id="code" name="code" value="{{ old('code', $addon->code) }}" required pattern="[a-z][a-z0-9_]*">
                    @error('code')<div class="hint" style="color:var(--err-fg)">{{ $message }}</div>@enderror
                </div>
            </div>
            <div class="field">
                <label for="category">Category</label>
                <select id="category" name="category" required>
                    @foreach ($categories as $key => $label)
                        <option value="{{ $key }}" @selected(old('category', $addon->category) === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="field">
                <label for="description">Description <span class="muted">(optional)</span></label>
                <textarea id="description" name="description" rows="2">{{ old('description', $addon->description) }}</textarea>
            </div>
            <div class="field">
                <label for="sort_order">Sort order</label>
                <input type="number" id="sort_order" name="sort_order" value="{{ old('sort_order', $addon->sort_order ?? 0) }}" min="0" max="9999">
            </div>
        </div>

        <div class="stack">
            <div class="card stack">
                <h2><x-icon name="billing" size="18"/> Pricing</h2>
                <div class="form-row">
                    <div class="field">
                        <label for="price">Price</label>
                        <input type="number" id="price" name="price" value="{{ $priceVal }}" min="0" step="0.01" required>
                        @error('price')<div class="hint" style="color:var(--err-fg)">{{ $message }}</div>@enderror
                    </div>
                    <div class="field">
                        <label for="currency">Currency</label>
                        <input type="text" id="currency" name="currency" value="{{ old('currency', $addon->currency) }}" maxlength="3" style="text-transform:uppercase">
                    </div>
                </div>
                <div class="form-row">
                    <div class="field">
                        <label for="billing_frequency">Billing frequency</label>
                        <select id="billing_frequency" name="billing_frequency">
                            @foreach ($billingFrequencies as $key => $label)
                                <option value="{{ $key }}" @selected(old('billing_frequency', $addon->billing_frequency) === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="field">
                        <label for="default_quantity">Default quantity</label>
                        <input type="number" id="default_quantity" name="default_quantity" value="{{ old('default_quantity', $addon->default_quantity ?? 1) }}" min="1">
                    </div>
                    <div class="field">
                        <label for="unit">Unit label <span class="muted">(optional)</span></label>
                        <input type="text" id="unit" name="unit" value="{{ old('unit', $addon->unit) }}" placeholder="per employee / month">
                    </div>
                </div>
            </div>

            <div class="card stack">
                <h2><x-icon name="registry" size="18"/> Linkage</h2>
                <div class="form-row">
                    <div class="field">
                        <label for="feature_key">Unlocks module <span class="muted">(optional)</span></label>
                        <select id="feature_key" name="feature_key">
                            <option value="">— none —</option>
                            @foreach ($features as $feature)
                                <option value="{{ $feature->key }}" @selected(old('feature_key', $addon->feature_key) === $feature->key)>{{ $feature->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="field">
                        <label for="capacity_meter_key">Tops up meter <span class="muted">(optional)</span></label>
                        <select id="capacity_meter_key" name="capacity_meter_key">
                            <option value="">— none —</option>
                            @foreach ($meters as $meter)
                                <option value="{{ $meter->key }}" @selected(old('capacity_meter_key', $addon->capacity_meter_key) === $meter->key)>{{ $meter->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="field">
                    <label>Applicable packages <span class="muted">(none = all packages)</span></label>
                    <div class="check-grid">
                        @foreach ($plans as $plan)
                            <label class="check"><input type="checkbox" name="plan_ids[]" value="{{ $plan->id }}" @checked(in_array($plan->id, old('plan_ids', $selectedPlans), true))> {{ $plan->name }}</label>
                        @endforeach
                    </div>
                </div>
            </div>

            <div class="btn-row">
                <button type="submit" class="btn btn-accent"><x-icon name="check" size="16"/> {{ $addon->exists ? 'Save' : 'Create add-on' }}</button>
                <a class="btn btn-ghost" href="{{ route('platform.addons') }}">Cancel</a>
            </div>
        </div>
    </form>
@endsection
