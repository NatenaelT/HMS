@extends('layouts.app')
@section('title', 'Platform · Provision tenant')

@section('content')
    <div class="page-head">
        <div>
            <a class="back-link" href="{{ route('platform.provisioning') }}"><x-icon name="arrow-left" size="15"/> Provisioning</a>
            <h1>Provision a tenant</h1>
            <p class="muted">Guided workflow. The idempotency key makes a resubmit safe — it never creates a duplicate.</p>
        </div>
    </div>

    <form method="POST" action="{{ route('platform.provisioning.store') }}" class="stack">
        @csrf
        <input type="hidden" name="idempotency_key" value="{{ old('idempotency_key', $idempotencyKey) }}">

        <div class="card stack">
            <h2>1–2 · Business &amp; subscription</h2>
            <div class="form-row">
                <div class="field">
                    <label for="name">Business name</label>
                    <input type="text" id="name" name="name" value="{{ old('name') }}" required placeholder="Blue Nile Resort">
                    @error('name')<div class="hint" style="color:var(--err-fg)">{{ $message }}</div>@enderror
                </div>
                <div class="field">
                    <label for="slug">Subdomain <span class="muted">(optional)</span></label>
                    <input type="text" id="slug" name="slug" value="{{ old('slug') }}" pattern="[a-z0-9-]*" placeholder="bluenile">
                    @error('slug')<div class="hint" style="color:var(--err-fg)">{{ $message }}</div>@enderror
                </div>
                <div class="field">
                    <label for="legal_name">Legal name <span class="muted">(optional)</span></label>
                    <input type="text" id="legal_name" name="legal_name" value="{{ old('legal_name') }}">
                </div>
            </div>
            <div class="field">
                <label for="plan_version_id">Subscription package</label>
                <select id="plan_version_id" name="plan_version_id">
                    <option value="">— none for now —</option>
                    @foreach ($plans as $plan)
                        @foreach ($plan->versions as $pv)
                            <option value="{{ $pv->id }}" @selected(old('plan_version_id') == $pv->id)>{{ $plan->name }} v{{ $pv->version }} — {{ number_format($pv->price_minor / 100, 2) }} {{ $pv->currency }}</option>
                        @endforeach
                    @endforeach
                </select>
            </div>
        </div>

        <div class="card stack">
            <h2>5–6 · Owner, language &amp; timezone</h2>
            <div class="form-row">
                <div class="field">
                    <label for="owner_name">Owner name <span class="muted">(optional)</span></label>
                    <input type="text" id="owner_name" name="owner_name" value="{{ old('owner_name') }}">
                </div>
                <div class="field">
                    <label for="owner_email">Owner email <span class="muted">(optional)</span></label>
                    <input type="email" id="owner_email" name="owner_email" value="{{ old('owner_email') }}">
                    @error('owner_email')<div class="hint" style="color:var(--err-fg)">{{ $message }}</div>@enderror
                </div>
            </div>
            <div class="form-row">
                <div class="field">
                    <label for="default_locale">Default language</label>
                    <select id="default_locale" name="default_locale">
                        <option value="en" @selected(old('default_locale', 'en') === 'en')>English</option>
                        <option value="am" @selected(old('default_locale') === 'am')>Amharic</option>
                    </select>
                </div>
                <div class="field">
                    <label for="timezone">Timezone</label>
                    <input type="text" id="timezone" name="timezone" value="{{ old('timezone', 'Africa/Addis_Ababa') }}">
                </div>
                <div class="field">
                    <label for="currency">Currency</label>
                    <input type="text" id="currency" name="currency" value="{{ old('currency', 'ETB') }}" maxlength="3" style="text-transform:uppercase">
                </div>
            </div>
            <p class="muted small">Roles, subdomain, branding defaults and the administration workspace are initialised automatically (steps 3–4, 7–9).</p>
        </div>

        <div class="btn-row">
            <button type="submit" class="btn btn-accent"><x-icon name="check" size="16"/> Provision</button>
            <a class="btn btn-ghost" href="{{ route('platform.provisioning') }}">Cancel</a>
        </div>
    </form>
@endsection
