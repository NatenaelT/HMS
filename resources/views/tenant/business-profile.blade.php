@extends('layouts.app')
@section('title', 'Business profile')

@section('content')
    <div class="card card--hero">
        <h1>Business profile</h1>
        <p class="muted">The identity of your business and the languages you work in. Your web address is set by Betanor and isn’t changed here.</p>
    </div>

    @if (session('status'))<div class="alert alert--ok">{{ session('status') }}</div>@endif
    @if ($errors->any())<div class="alert alert--err">{{ $errors->first() }}</div>@endif

    <form method="POST" action="{{ route('business-profile.update') }}" class="card stack">
        @csrf @method('PUT')
        <div class="form-row">
            <div class="field"><label for="name">Trading name</label><input type="text" id="name" name="name" value="{{ old('name', $tenant->name) }}" required></div>
            <div class="field"><label for="legal_name">Registered legal name</label><input type="text" id="legal_name" name="legal_name" value="{{ old('legal_name', $tenant->legal_name) }}"></div>
        </div>
        <div class="form-row">
            <div class="field"><label for="currency">Currency</label><input type="text" id="currency" name="currency" value="{{ old('currency', $tenant->currency) }}" maxlength="3" required></div>
            <div class="field"><label for="timezone">Timezone</label><input type="text" id="timezone" name="timezone" value="{{ old('timezone', $tenant->timezone) }}" required></div>
        </div>
        <div class="form-row">
            <div class="field">
                <label for="default_locale">Default language</label>
                <select id="default_locale" name="default_locale">
                    @foreach ($locales as $code => $label)<option value="{{ $code }}" @selected($tenant->default_locale === $code)>{{ $label }}</option>@endforeach
                </select>
            </div>
            <div class="field">
                <label>Enabled languages</label>
                @foreach ($locales as $code => $label)
                    <label class="perm-option"><input type="checkbox" name="enabled_locales[]" value="{{ $code }}" @checked(in_array($code, (array) $tenant->enabled_locales, true))> <span>{{ $label }}</span></label>
                @endforeach
            </div>
        </div>
        <div class="btn-row"><button class="btn btn-accent">Save profile</button></div>
    </form>
@endsection
