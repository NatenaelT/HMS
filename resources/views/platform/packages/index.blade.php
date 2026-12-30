@extends('layouts.app')
@section('title', 'Platform · Packages')

@section('content')
    <div class="page-head">
        <div>
            <h1>Subscription packages</h1>
            <p class="muted">Build and version commercial packages. Published versions stay fixed for existing subscribers.</p>
        </div>
        @if ($canManage)
            <a class="btn btn-accent" href="{{ route('platform.packages.create') }}"><x-icon name="plus" size="16"/> New package</a>
        @endif
    </div>

    <x-help area="platform.packages" />

    @forelse ($plans as $plan)
        @php $latest = $plan->versions->first(); @endphp
        <div class="card stack">
            <div class="row between">
                <h2><a href="{{ route('platform.packages.show', $plan) }}">{{ $plan->name }}</a> <code class="muted">{{ $plan->key }}</code></h2>
                <span class="badge {{ $plan->is_active ? 'badge--ok' : 'badge--muted' }}">{{ $plan->is_active ? 'Active' : 'Inactive' }}</span>
            </div>
            @if ($plan->description)<p class="muted small">{{ $plan->description }}</p>@endif
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Version</th><th>Monthly</th><th>State</th><th class="num">Subscribers</th></tr></thead>
                    <tbody>
                    @foreach ($plan->versions as $version)
                        <tr>
                            <td>v{{ $version->version }}</td>
                            <td class="mono">{{ number_format($version->price_minor / 100, 2) }} {{ $version->currency }}</td>
                            <td><span class="badge {{ $version->state === 'published' ? 'badge--ok' : ($version->state === 'draft' ? 'badge--warn' : 'badge--muted') }}">{{ ucfirst($version->state) }}</span></td>
                            <td class="num">{{ $subscriberCounts[$version->id] ?? 0 }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="btn-row">
                <a class="btn btn-ghost btn-sm" href="{{ route('platform.packages.show', $plan) }}">Open</a>
            </div>
        </div>
    @empty
        <div class="card">
            <div class="empty">
                <div class="empty__icon"><x-icon name="plans" size="30"/></div>
                <h2>No packages yet</h2>
                <p class="muted">Create your first subscription package.</p>
            </div>
        </div>
    @endforelse
@endsection
