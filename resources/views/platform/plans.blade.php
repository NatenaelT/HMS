@extends('layouts.app')
@section('title', 'Platform · Plans')

@section('content')
    <div class="page-head">
        <div>
            <h1>Plans &amp; pricing</h1>
            <p class="muted">The subscription catalogue offered to tenants.</p>
        </div>
    </div>

    <x-help area="platform.plans" />

    @forelse ($plans as $plan)
        <div class="card stack">
            <div class="row between">
                <h2><x-icon name="plans" size="18"/> {{ $plan->name }} <code class="muted">{{ $plan->key }}</code></h2>
                <span class="badge {{ $plan->is_active ? 'badge--ok' : 'badge--muted' }}">{{ $plan->is_active ? 'Active' : 'Inactive' }}</span>
            </div>
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Version</th><th>Price</th><th>Billing</th><th>Trial</th><th>State</th><th class="num">Subscribers</th></tr></thead>
                    <tbody>
                    @foreach ($plan->versions as $version)
                        <tr>
                            <td>v{{ $version->version }}</td>
                            <td class="mono">{{ number_format($version->price_minor / 100, 2) }} {{ $version->currency }}</td>
                            <td>{{ ucfirst($version->billing_period) }}</td>
                            <td>{{ $version->trial_days ? $version->trial_days.' days' : '—' }}</td>
                            <td>
                                <span class="badge {{ $version->state === 'published' ? 'badge--ok' : ($version->state === 'draft' ? 'badge--warn' : 'badge--muted') }}">{{ ucfirst($version->state) }}</span>
                            </td>
                            <td class="num">{{ $subscriberCounts[$version->id] ?? 0 }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @empty
        <div class="card">
            <div class="empty">
                <div class="empty__icon"><x-icon name="plans" size="30"/></div>
                <h2>No plans defined</h2>
                <p class="muted">Seed the commercial catalogue to populate plans.</p>
            </div>
        </div>
    @endforelse
@endsection
