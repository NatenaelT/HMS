@extends('layouts.app')
@section('title', 'Platform · Onboard tenant')

@section('content')
    <div class="page-head">
        <div>
            <a class="back-link" href="{{ route('platform.tenants') }}"><x-icon name="arrow-left" size="15"/> Tenants</a>
            <h1>Onboard a new tenant</h1>
            <p class="muted">Creates the business, its owner login, subdomain and subscription in one step.</p>
        </div>
    </div>

    <x-help area="platform.tenant.create" />

    <form method="POST" action="{{ route('platform.tenants.store') }}" class="grid grid--2" style="align-items:start">
        @csrf

        <div class="card stack">
            <h2><x-icon name="tenants" size="18"/> Business</h2>
            <div class="field">
                <label for="name">Business name</label>
                <input type="text" id="name" name="name" value="{{ old('name') }}" required autofocus placeholder="Addis Grand Hotel">
                @error('name')<div class="hint" style="color:var(--err-fg)">{{ $message }}</div>@enderror
            </div>
            <div class="field">
                <label for="slug">Subdomain <span class="muted">(optional — derived from the name)</span></label>
                <input type="text" id="slug" name="slug" value="{{ old('slug') }}" placeholder="addisgrand" pattern="[a-z0-9-]*">
                <div class="hint">Customers reach the tenant at <code><span data-slug-preview>your-slug</span>.{{ config('betanor.root_domain') }}</code>. Permanent once set.</div>
                @error('slug')<div class="hint" style="color:var(--err-fg)">{{ $message }}</div>@enderror
            </div>
            <div class="field">
                <label for="legal_name">Legal name <span class="muted">(optional)</span></label>
                <input type="text" id="legal_name" name="legal_name" value="{{ old('legal_name') }}" placeholder="Addis Grand Hospitality PLC">
            </div>
            <div class="form-row">
                <div class="field">
                    <label for="currency">Currency</label>
                    <input type="text" id="currency" name="currency" value="{{ old('currency', 'ETB') }}" maxlength="3" style="text-transform:uppercase">
                </div>
                <div class="field">
                    <label for="default_locale">Default language</label>
                    <select id="default_locale" name="default_locale">
                        <option value="en" @selected(old('default_locale')==='en')>English</option>
                        <option value="am" @selected(old('default_locale')==='am')>Amharic</option>
                    </select>
                </div>
            </div>
            <div class="field">
                <label for="timezone">Timezone</label>
                <input type="text" id="timezone" name="timezone" value="{{ old('timezone', 'Africa/Addis_Ababa') }}">
            </div>
        </div>

        <div class="stack">
            <div class="card stack">
                <h2><x-icon name="user" size="18"/> Owner account</h2>
                <p class="muted small">This person gets a login and the full owner role for the new business.</p>
                <div class="field">
                    <label for="owner_name">Owner name</label>
                    <input type="text" id="owner_name" name="owner_name" value="{{ old('owner_name') }}" required placeholder="Hanna Bekele">
                    @error('owner_name')<div class="hint" style="color:var(--err-fg)">{{ $message }}</div>@enderror
                </div>
                <div class="field">
                    <label for="owner_email">Owner email</label>
                    <input type="email" id="owner_email" name="owner_email" value="{{ old('owner_email') }}" required placeholder="owner@example.com">
                    @error('owner_email')<div class="hint" style="color:var(--err-fg)">{{ $message }}</div>@enderror
                </div>
                <div class="field">
                    <label for="owner_password">Temporary password <span class="muted">(optional)</span></label>
                    <input type="text" id="owner_password" name="owner_password" value="{{ old('owner_password') }}" placeholder="Leave blank to auto-generate">
                    <div class="hint">If blank, a strong password is generated; the owner resets it on first sign-in.</div>
                    @error('owner_password')<div class="hint" style="color:var(--err-fg)">{{ $message }}</div>@enderror
                </div>
            </div>

            <div class="card stack">
                <h2><x-icon name="plans" size="18"/> Subscription <span class="muted small">(optional)</span></h2>
                <div class="field">
                    <label for="plan_version_id">Starting plan</label>
                    <select id="plan_version_id" name="plan_version_id">
                        <option value="">No plan yet</option>
                        @foreach ($plans as $plan)
                            @foreach ($plan->versions as $version)
                                <option value="{{ $version->id }}" @selected((int) old('plan_version_id') === $version->id)>
                                    {{ $plan->name }} · v{{ $version->version }} · {{ number_format($version->price_minor / 100, 2) }} {{ $version->currency }}/{{ $version->billing_period }}
                                </option>
                            @endforeach
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="card">
                <div class="btn-row">
                    <button type="submit" class="btn btn-accent"><x-icon name="check" size="16"/> Create &amp; onboard</button>
                    <a class="btn btn-ghost" href="{{ route('platform.tenants') }}">Cancel</a>
                </div>
            </div>
        </div>
    </form>

    <script>
        (function () {
            var name = document.getElementById('name'),
                slug = document.getElementById('slug'),
                preview = document.querySelector('[data-slug-preview]');
            function slugify(v) { return v.toLowerCase().trim().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, ''); }
            function sync() { var v = slug.value ? slugify(slug.value) : slugify(name.value); if (preview) preview.textContent = v || 'your-slug'; }
            name && name.addEventListener('input', sync);
            slug && slug.addEventListener('input', sync);
            sync();
        })();
    </script>
@endsection
