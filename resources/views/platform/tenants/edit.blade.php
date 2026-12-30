@extends('layouts.app')
@section('title', 'Platform · Edit '.$tenant->name)

@section('content')
    <div class="page-head">
        <div>
            <a class="back-link" href="{{ route('platform.tenants.show', $tenant) }}"><x-icon name="arrow-left" size="15"/> {{ $tenant->name }}</a>
            <h1>Edit tenant</h1>
            <p class="muted">The subdomain <code>{{ $tenant->slug }}</code> is permanent and cannot be changed.</p>
        </div>
    </div>

    <form method="POST" action="{{ route('platform.tenants.update', $tenant) }}" class="card stack" style="max-width:640px">
        @csrf @method('PUT')
        <div class="field">
            <label for="name">Business name</label>
            <input type="text" id="name" name="name" value="{{ old('name', $tenant->name) }}" required>
            @error('name')<div class="hint" style="color:var(--err-fg)">{{ $message }}</div>@enderror
        </div>
        <div class="field">
            <label for="legal_name">Legal name</label>
            <input type="text" id="legal_name" name="legal_name" value="{{ old('legal_name', $tenant->legal_name) }}">
        </div>
        <div class="form-row">
            <div class="field">
                <label for="currency">Currency</label>
                <input type="text" id="currency" name="currency" value="{{ old('currency', $tenant->currency) }}" maxlength="3" style="text-transform:uppercase">
            </div>
            <div class="field">
                <label for="default_locale">Default language</label>
                <select id="default_locale" name="default_locale">
                    <option value="en" @selected($tenant->default_locale==='en')>English</option>
                    <option value="am" @selected($tenant->default_locale==='am')>Amharic</option>
                </select>
            </div>
        </div>
        <div class="field">
            <label for="timezone">Timezone</label>
            <input type="text" id="timezone" name="timezone" value="{{ old('timezone', $tenant->timezone) }}">
        </div>
        <div class="btn-row">
            <button type="submit" class="btn btn-accent"><x-icon name="check" size="16"/> Save changes</button>
            <a class="btn btn-ghost" href="{{ route('platform.tenants.show', $tenant) }}">Cancel</a>
        </div>
    </form>
@endsection
