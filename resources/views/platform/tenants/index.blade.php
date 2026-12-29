@extends('layouts.app')
@section('title', 'Platform · Tenants')

@section('content')
    <x-help area="platform.tenants" />

    <div class="page-head">
        <div>
            <h1>Tenants</h1>
            <p class="muted">Control-plane directory · {{ $tenants->count() }} tenant(s).</p>
        </div>
        <a class="btn btn-accent" href="{{ route('platform.tenants.create') }}"><x-icon name="plus" size="16"/> New tenant</a>
    </div>

    <div class="card">
        @if ($tenants->isEmpty())
            <div class="empty">
                <div class="empty__icon"><x-icon name="tenants" size="30"/></div>
                <h2>No tenants yet</h2>
                <p class="muted">Onboard your first hotel or restaurant to get started.</p>
                <a class="btn btn-accent" href="{{ route('platform.tenants.create') }}"><x-icon name="plus" size="16"/> Onboard a tenant</a>
            </div>
        @else
            <div class="table-wrap">
                <table>
                    <thead><tr><th>Name</th><th>Subdomain</th><th>Status</th><th>Locale</th><th>Subscription</th><th class="right">Actions</th></tr></thead>
                    <tbody>
                    @foreach ($tenants as $tenant)
                        @php($sub = ($subscriptions[$tenant->id] ?? collect())->first())
                        <tr>
                            <td>
                                <a href="{{ route('platform.tenants.show', $tenant) }}"><strong>{{ $tenant->name }}</strong></a>
                                @if ($tenant->legal_name)<div class="muted small">{{ $tenant->legal_name }}</div>@endif
                            </td>
                            <td><code>{{ $tenant->slug }}</code></td>
                            <td>
                                @if ($tenant->status === 'active')
                                    <span class="badge badge--ok"><span class="dot"></span> Active</span>
                                @elseif ($tenant->status === 'suspended')
                                    <span class="badge badge--warn"><span class="dot"></span> Suspended</span>
                                @else
                                    <span class="badge badge--muted">{{ ucfirst($tenant->status) }}</span>
                                @endif
                            </td>
                            <td>{{ strtoupper($tenant->default_locale) }}</td>
                            <td class="muted">
                                @if ($sub)
                                    {{ $sub->planVersion->plan->name }} <span class="small">v{{ $sub->planVersion->version }}</span> · {{ $sub->state }}
                                @else <span class="badge badge--muted">No plan</span> @endif
                            </td>
                            <td class="right nowrap">
                                <a class="btn btn-ghost btn-sm" href="{{ route('platform.tenants.show', $tenant) }}">Manage</a>
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
@endsection
