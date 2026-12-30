@extends('layouts.app')
@section('title', 'Platform · Add-ons')

@section('content')
    <div class="page-head">
        <div>
            <h1>Add-ons</h1>
            <p class="muted">Monetizable extras — capacity top-ups, optional modules and services.</p>
        </div>
        @if ($canManage)
            <a class="btn btn-accent" href="{{ route('platform.addons.create') }}"><x-icon name="plus" size="16"/> New add-on</a>
        @endif
    </div>

    <x-help area="platform.addons" />

    <div class="card stack">
        <div class="table-wrap">
            <table>
                <thead>
                    <tr><th>Add-on</th><th>Category</th><th>Price</th><th>Billing</th><th>Packages</th><th>Status</th>@if ($canManage)<th></th>@endif</tr>
                </thead>
                <tbody>
                @forelse ($addons as $addon)
                    <tr>
                        <td><strong>{{ $addon->name }}</strong><div><code class="muted">{{ $addon->code }}</code> @if($addon->unit)<span class="muted small">{{ $addon->unit }}</span>@endif</div></td>
                        <td class="small">{{ $categories[$addon->category] ?? $addon->category }}</td>
                        <td class="mono">{{ number_format($addon->price_minor / 100, 2) }} {{ $addon->currency }}</td>
                        <td class="small">{{ ucfirst(str_replace('_', ' ', $addon->billing_frequency)) }}</td>
                        <td class="small muted">{{ $addon->appliesToAllPackages() ? 'All packages' : $addon->plans->pluck('name')->join(', ') }}</td>
                        <td><span class="badge {{ $addon->is_active ? 'badge--ok' : 'badge--muted' }}">{{ $addon->is_active ? 'Active' : 'Inactive' }}</span></td>
                        @if ($canManage)
                            <td class="num">
                                <div class="btn-row">
                                    <a class="btn btn-ghost btn-sm" href="{{ route('platform.addons.edit', $addon) }}"><x-icon name="edit" size="14"/></a>
                                    @if ($addon->is_active)
                                        <form method="POST" action="{{ route('platform.addons.deactivate', $addon) }}">@csrf<button class="btn btn-ghost btn-sm" type="submit"><x-icon name="pause" size="14"/></button></form>
                                    @else
                                        <form method="POST" action="{{ route('platform.addons.activate', $addon) }}">@csrf<button class="btn btn-ghost btn-sm" type="submit"><x-icon name="play" size="14"/></button></form>
                                    @endif
                                </div>
                            </td>
                        @endif
                    </tr>
                @empty
                    <tr><td colspan="7"><div class="empty"><div class="empty__icon"><x-icon name="sparkle" size="30"/></div><h2>No add-ons yet</h2><p class="muted">Create your first add-on.</p></div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
