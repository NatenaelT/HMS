@extends('layouts.app')
@section('title', 'Custom domains')

@section('content')
    <div class="card card--hero">
        <h1>Custom domains</h1>
        <p class="muted">Point your own domain (for example <span class="mono">www.yourhotel.com</span>) at your Betanor site. Request it here, add the DNS records we show you, and the platform team verifies and switches it on.</p>
    </div>

    <div class="card">
        <h2>Request a domain</h2>
        <form method="POST" action="{{ route('domains.request') }}">
            @csrf
            <div class="form-row">
                <div class="field">
                    <label for="host">Domain name</label>
                    <input type="text" id="host" name="host" value="{{ old('host') }}" placeholder="www.yourhotel.com" autocomplete="off">
                    <div class="hint">A domain you own. Subdomains of {{ $rootDomain }} are managed by the platform and can’t be added here.</div>
                </div>
                <div class="field" style="flex:0 0 auto">
                    <label>&nbsp;</label>
                    <button type="submit">Request domain</button>
                </div>
            </div>
        </form>
    </div>

    @forelse ($domains as $domain)
        @php
            $badge = match ($domain->status) {
                'active' => 'badge--ok', 'failed' => 'badge--err',
                'retired' => 'badge--muted', default => 'badge--warn',
            };
            $ins = $instructions[$domain->id];
        @endphp
        <div class="card">
            <div class="card__head">
                <div>
                    <h2 style="margin-bottom:4px">{{ $domain->host }}</h2>
                    <span class="badge {{ $badge }}"><span class="dot"></span> {{ $domain->statusLabel() }}</span>
                </div>
            </div>

            @if ($domain->last_error)
                <div class="alert alert--err">{{ $domain->last_error }}</div>
            @endif

            @if (in_array($domain->status, ['requested', 'dns_pending', 'tls_pending', 'failed']))
                <p class="muted">Create these DNS records at your domain provider:</p>
                <div class="table-wrap">
                    <table>
                        <thead><tr><th>Type</th><th>Name / host</th><th>Value</th></tr></thead>
                        <tbody>
                            <tr><td>TXT</td><td class="mono">{{ $ins['verification_txt_name'] }}</td><td class="mono">{{ $ins['verification_txt_value'] }}</td></tr>
                            <tr><td>CNAME</td><td class="mono">{{ $domain->host }}</td><td class="mono">{{ $ins['cname_target'] }}</td></tr>
                        </tbody>
                    </table>
                </div>
                <p class="hint">{{ $ins['note'] }}</p>
            @elseif ($domain->status === 'active')
                <p class="muted">✓ Live. Visitors can reach your site at <a href="https://{{ $domain->host }}">{{ $domain->host }}</a>.</p>
            @endif
        </div>
    @empty
        <div class="empty">
            <div class="empty__icon">🔗</div>
            <h2>No custom domains yet</h2>
            <p>Request one above to use your own web address.</p>
        </div>
    @endforelse
@endsection
