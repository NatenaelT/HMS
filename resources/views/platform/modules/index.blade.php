@extends('layouts.app')
@section('title', 'Platform · Module registry')

@php
    $releaseBadge = [
        'production_ready' => 'badge--ok',
        'beta' => 'badge--info',
        'testing' => 'badge--warn',
        'under_development' => 'badge--warn',
        'planned' => 'badge--muted',
        'deprecated' => 'badge--muted',
        'disabled' => 'badge--muted',
    ];
@endphp

@section('content')
    <div class="page-head">
        <div>
            <h1>Module registry</h1>
            <p class="muted">The central catalogue of Betanor ERP modules. Packages grant modules through entitlement flags — registering a module never needs a code change.</p>
        </div>
        @if ($canManage)
            <a class="btn btn-accent" href="{{ route('platform.modules.create') }}"><x-icon name="plus" size="16"/> Register module</a>
        @endif
    </div>

    <x-help area="platform.modules" />

    <div class="grid grid--3">
        <div class="card stat"><span class="stat__label">Registered modules</span><span class="stat__value">{{ $total }}</span></div>
        <div class="card stat"><span class="stat__label">Implemented</span><span class="stat__value">{{ $implemented }}</span></div>
        <div class="card stat"><span class="stat__label">Commercially available</span><span class="stat__value">{{ $commercial }}</span></div>
    </div>

    <form method="GET" action="{{ route('platform.modules') }}" class="card stack">
        <div class="form-row">
            <div class="field">
                <label for="q">Search</label>
                <input type="search" id="q" name="q" value="{{ $filters['q'] }}" placeholder="Name or code">
            </div>
            <div class="field">
                <label for="category">Category</label>
                <select id="category" name="category">
                    <option value="">All categories</option>
                    @foreach ($categories as $key => $label)
                        <option value="{{ $key }}" @selected($filters['category'] === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="field">
                <label for="release">Release status</label>
                <select id="release" name="release">
                    <option value="">All statuses</option>
                    @foreach ($releaseStatuses as $key => $label)
                        <option value="{{ $key }}" @selected($filters['release'] === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
        </div>
        <div class="btn-row">
            <button type="submit" class="btn btn-accent">Filter</button>
            <a class="btn btn-ghost" href="{{ route('platform.modules') }}">Reset</a>
        </div>
    </form>

    @forelse ($groups as $categoryKey => $modules)
        <div class="card stack">
            <h2>{{ $categories[$categoryKey] ?? $categoryKey }} <span class="muted">({{ $modules->count() }})</span></h2>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr>
                            <th>Module</th>
                            <th>Amharic</th>
                            <th>Release</th>
                            <th>Entitlement</th>
                            <th>Availability</th>
                            <th>Dependencies</th>
                            @if ($canManage)<th></th>@endif
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($modules as $module)
                            <tr>
                                <td>
                                    <strong>{{ $module->name_en }}</strong>
                                    <div><code class="muted">{{ $module->code }}</code> <span class="muted small">v{{ $module->version }}</span></div>
                                </td>
                                <td dir="auto">{{ $module->name_am }}</td>
                                <td><span class="badge {{ $releaseBadge[$module->release_status] ?? 'badge--muted' }}">{{ $module->release_label }}</span></td>
                                <td>
                                    @if ($module->feature_key)
                                        <code class="muted">{{ $module->feature_key }}</code>
                                    @else
                                        <span class="muted small">roadmap</span>
                                    @endif
                                </td>
                                <td>
                                    @if ($module->isCommerciallyAvailable())
                                        <span class="badge badge--ok">Available</span>
                                    @else
                                        <span class="badge badge--muted">Not sellable</span>
                                    @endif
                                </td>
                                <td class="small muted">
                                    @forelse ($module->dependencies as $dep){{ $dep->code }}@if (!$loop->last), @endif @empty — @endforelse
                                </td>
                                @if ($canManage)
                                    <td class="num"><a class="btn btn-ghost btn-sm" href="{{ route('platform.modules.edit', $module) }}"><x-icon name="edit" size="14"/> Edit</a></td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @empty
        <div class="card">
            <div class="empty">
                <div class="empty__icon"><x-icon name="registry" size="30"/></div>
                <h2>No modules match</h2>
                <p class="muted">Adjust the filters, or seed the catalogue with <code>php artisan db:seed</code>.</p>
            </div>
        </div>
    @endforelse
@endsection
