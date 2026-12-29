@extends('layouts.app')
@section('title', 'Custom domains')

@php
    $nextStates = [
        'requested' => ['dns_pending' => 'Begin DNS check', 'failed' => 'Mark failed', 'retired' => 'Retire'],
        'dns_pending' => ['tls_pending' => 'DNS verified → issue TLS', 'failed' => 'Mark failed', 'retired' => 'Retire'],
        'tls_pending' => ['active' => 'TLS issued → activate', 'failed' => 'Mark failed', 'retired' => 'Retire'],
        'active' => ['retired' => 'Retire', 'failed' => 'Mark failed'],
        'failed' => ['dns_pending' => 'Retry DNS check', 'retired' => 'Retire'],
        'retired' => [],
    ];
    $badgeFor = fn ($s) => match ($s) {
        'active' => 'badge--ok', 'failed' => 'badge--err', 'retired' => 'badge--muted', default => 'badge--warn',
    };
@endphp

@section('content')
    <div class="card card--hero">
        <h1>Custom domains</h1>
        <p class="muted">Tenant-requested domains across the platform. Verify DNS and TLS out of band, then advance each domain. A domain only routes traffic once it is <strong>active</strong>; everything else stays fail-closed.</p>
    </div>

    @forelse ($domains as $domain)
        @php $ins = $instructionsFor($domain); @endphp
        <div class="card">
            <div class="card__head between" style="width:100%">
                <div>
                    <h2 style="margin-bottom:4px">{{ $domain->host }}</h2>
                    <span class="muted">{{ $domain->tenant?->name ?? '—' }}</span>
                    &nbsp;<span class="badge {{ $badgeFor($domain->status) }}"><span class="dot"></span> {{ $domain->statusLabel() }}</span>
                </div>
            </div>

            @if ($domain->last_error)<div class="alert alert--err">{{ $domain->last_error }}</div>@endif

            <div class="table-wrap">
                <table>
                    <thead><tr><th>Record to verify</th><th>Name</th><th>Value</th></tr></thead>
                    <tbody>
                        <tr><td>TXT (control)</td><td class="mono">{{ $ins['verification_txt_name'] }}</td><td class="mono">{{ $ins['verification_txt_value'] }}</td></tr>
                        <tr><td>CNAME (routing)</td><td class="mono">{{ $domain->host }}</td><td class="mono">{{ $ins['cname_target'] }}</td></tr>
                    </tbody>
                </table>
            </div>

            @if (! empty($nextStates[$domain->status]))
                <div class="btn-row" style="margin-top:14px">
                    @foreach ($nextStates[$domain->status] as $to => $label)
                        <form method="POST" action="{{ route('platform.domains.transition', $domain) }}"
                              @if (in_array($to, ['failed', 'retired'])) data-confirm="Move {{ $domain->host }} to {{ $to }}?" @endif>
                            @csrf
                            <input type="hidden" name="to" value="{{ $to }}">
                            <button type="submit" class="btn-sm {{ $to === 'active' ? 'btn-accent' : ($to === 'failed' || $to === 'retired' ? 'btn-danger' : 'btn-ghost') }}">{{ $label }}</button>
                        </form>
                    @endforeach
                </div>
            @endif
        </div>
    @empty
        <div class="empty">
            <div class="empty__icon">🔗</div>
            <h2>No custom domains requested</h2>
            <p>Tenant admins request custom domains from their own console.</p>
        </div>
    @endforelse
@endsection
