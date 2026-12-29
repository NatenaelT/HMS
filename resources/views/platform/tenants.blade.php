@extends('layouts.app')
@section('title', 'Platform · Tenants')

@section('content')
    <div class="card">
        <h1>Platform — Tenants</h1>
        <p class="muted">Control-plane directory. {{ $tenants->count() }} tenant(s).</p>
        <table>
            <thead><tr><th>Name</th><th>Slug</th><th>Status</th><th>Default locale</th><th>Subscription</th></tr></thead>
            <tbody>
            @foreach ($tenants as $tenant)
                <tr>
                    <td>{{ $tenant->name }}</td>
                    <td><code>{{ $tenant->slug }}</code></td>
                    <td><span class="pill">{{ $tenant->status }}</span></td>
                    <td>{{ strtoupper($tenant->default_locale) }}</td>
                    <td class="muted">
                        @php($sub = ($subscriptions[$tenant->id] ?? collect())->first())
                        @if ($sub)
                            {{ $sub->planVersion->plan->name }} v{{ $sub->planVersion->version }} · {{ $sub->state }}
                        @else — @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
@endsection
