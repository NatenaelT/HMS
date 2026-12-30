@php
    /** @var \App\Domain\Commercial\Models\PlanVersion|null $version */
    $version = $version ?? null;
    $includedIds = $includedIds ?? [];
    $optionalIds = $optionalIds ?? [];
    $limitMap = $limitMap ?? collect();
    $money = fn ($minor) => $minor !== null ? number_format($minor / 100, 2, '.', '') : '';
    $v = fn ($field, $default = null) => old($field, $version?->{$field} ?? $default);
@endphp

<div class="card stack">
    <h2><x-icon name="billing" size="18"/> Pricing</h2>
    <div class="form-row">
        <div class="field">
            <label for="currency">Currency</label>
            <input type="text" id="currency" name="currency" value="{{ old('currency', $version?->currency ?? 'ETB') }}" maxlength="3" style="text-transform:uppercase" required>
        </div>
        <div class="field">
            <label for="billing_period">Default billing cycle</label>
            <select id="billing_period" name="billing_period" required>
                @foreach ($billingPeriods as $key => $label)
                    <option value="{{ $key }}" @selected(old('billing_period', $version?->billing_period ?? 'monthly') === $key)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
    </div>
    <div class="form-row">
        <div class="field">
            <label for="price">Monthly price</label>
            <input type="number" id="price" name="price" value="{{ old('price', $money($version?->price_minor ?? 0)) }}" min="0" step="0.01" required>
            @error('price')<div class="hint" style="color:var(--err-fg)">{{ $message }}</div>@enderror
        </div>
        <div class="field">
            <label for="quarterly_price">Quarterly price <span class="muted">(optional)</span></label>
            <input type="number" id="quarterly_price" name="quarterly_price" value="{{ old('quarterly_price', $money($version?->quarterly_price_minor)) }}" min="0" step="0.01">
        </div>
        <div class="field">
            <label for="annual_price">Annual price <span class="muted">(optional)</span></label>
            <input type="number" id="annual_price" name="annual_price" value="{{ old('annual_price', $money($version?->annual_price_minor)) }}" min="0" step="0.01">
        </div>
    </div>
    <div class="form-row">
        <div class="field">
            <label for="setup_fee">Setup fee <span class="muted">(optional)</span></label>
            <input type="number" id="setup_fee" name="setup_fee" value="{{ old('setup_fee', $money($version?->setup_fee_minor ?? 0)) }}" min="0" step="0.01">
        </div>
        <div class="field">
            <label for="trial_days">Trial days</label>
            <input type="number" id="trial_days" name="trial_days" value="{{ $v('trial_days', 0) }}" min="0" max="3650">
            <div class="hint">0 = no trial.</div>
        </div>
        <div class="field">
            <label for="grace_days">Renewal grace (days)</label>
            <input type="number" id="grace_days" name="grace_days" value="{{ $v('grace_days', 0) }}" min="0" max="3650">
        </div>
    </div>
    <label class="check"><input type="checkbox" name="premium_support" value="1" @checked(old('premium_support', $version?->premium_support))> Premium support included</label>
</div>

<div class="card stack">
    <h2><x-icon name="registry" size="18"/> Modules</h2>
    <p class="muted small">Included modules ship with the package; optional modules are purchasable add-ons.</p>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Module (entitlement flag)</th><th class="num">Included</th><th class="num">Optional</th></tr></thead>
            <tbody>
            @foreach ($features as $feature)
                <tr>
                    <td>{{ $feature->name }} <code class="muted">{{ $feature->key }}</code></td>
                    <td class="num"><input type="checkbox" name="included_feature_ids[]" value="{{ $feature->id }}" @checked(in_array($feature->id, old('included_feature_ids', $includedIds), true))></td>
                    <td class="num"><input type="checkbox" name="optional_feature_ids[]" value="{{ $feature->id }}" @checked(in_array($feature->id, old('optional_feature_ids', $optionalIds), true))></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</div>

<div class="card stack">
    <h2><x-icon name="health" size="18"/> Capacity limits</h2>
    <p class="muted small">Leave both blank for unlimited. Hard limit blocks; soft limit warns.</p>
    <div class="table-wrap">
        <table>
            <thead><tr><th>Meter</th><th class="num">Soft (warn)</th><th class="num">Hard (block)</th></tr></thead>
            <tbody>
            @foreach ($meters as $meter)
                @php $lim = $limitMap->get($meter->id); @endphp
                <tr>
                    <td>{{ $meter->name }} <code class="muted">{{ $meter->key }}</code></td>
                    <td class="num"><input type="number" name="limits[{{ $meter->id }}][soft]" value="{{ old('limits.'.$meter->id.'.soft', $lim?->soft_limit) }}" min="0" style="max-width:8rem"></td>
                    <td class="num"><input type="number" name="limits[{{ $meter->id }}][hard]" value="{{ old('limits.'.$meter->id.'.hard', $lim?->hard_limit) }}" min="0" style="max-width:8rem"></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</div>
