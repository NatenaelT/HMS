@extends('layouts.app')
@section('title', 'Business structure')

@php $props = $tree['properties']; $depts = $tree['departments']; $orphans = $tree['orphan_outlets']; @endphp

@section('content')
    <div class="card card--hero">
        <h1>Business structure</h1>
        <p class="muted">Set up how {{ $tenant->name }} is organised: your properties and the buildings and floors inside them, your outlets and their stations, and your departments. Everything here belongs only to your business.</p>
    </div>

    <x-help area="tenant.structure" />

    @if (session('status'))<div class="alert alert--ok">{{ session('status') }}</div>@endif
    @if ($errors->any())<div class="alert alert--err">{{ $errors->first() }}</div>@endif

    {{-- Properties, each with buildings → floors and outlets → stations. --}}
    <div class="card stack">
        <h2>Properties</h2>
        @forelse ($props as $property)
            <div class="nested">
                <div class="form-row form-row--inline">
                    <form method="POST" action="{{ route('structure.update', ['type' => 'property', 'id' => $property->id]) }}" class="form-row form-row--inline inline-form">
                        @csrf @method('PUT')
                        <input type="text" name="name" value="{{ $property->name }}" required aria-label="Property name">
                        <input type="text" name="timezone" value="{{ $property->timezone }}" placeholder="Timezone" aria-label="Timezone">
                        <select name="status" aria-label="Status"><option value="active" @selected($property->status==='active')>Active</option><option value="inactive" @selected($property->status==='inactive')>Inactive</option></select>
                        <button class="btn btn-sm btn-accent">Save</button>
                    </form>
                    @include('tenant.partials.delete-btn', ['type' => 'property', 'id' => $property->id])
                </div>

                {{-- Buildings & floors --}}
                <div class="nested__group">
                    <h3>Buildings &amp; floors</h3>
                    @forelse ($property->buildings as $building)
                        <div class="form-row form-row--inline">
                            <form method="POST" action="{{ route('structure.update', ['type' => 'building', 'id' => $building->id]) }}" class="form-row form-row--inline inline-form">
                                @csrf @method('PUT')
                                <input type="hidden" name="property_id" value="{{ $property->id }}">
                                <span class="badge badge--muted">Building</span>
                                <input type="text" name="name" value="{{ $building->name }}" required aria-label="Building name">
                                <input type="text" name="code" value="{{ $building->code }}" placeholder="Code" aria-label="Code">
                                <input type="hidden" name="status" value="{{ $building->status }}">
                                <button class="btn btn-sm btn-accent">Save</button>
                            </form>
                            @include('tenant.partials.delete-btn', ['type' => 'building', 'id' => $building->id])
                        </div>
                        <div class="nested__group">
                            @foreach ($building->floors as $floor)
                                <div class="form-row form-row--inline">
                                    <form method="POST" action="{{ route('structure.update', ['type' => 'floor', 'id' => $floor->id]) }}" class="form-row form-row--inline inline-form">
                                        @csrf @method('PUT')
                                        <input type="hidden" name="building_id" value="{{ $building->id }}">
                                        <span class="badge badge--info">Floor</span>
                                        <input type="text" name="name" value="{{ $floor->name }}" required aria-label="Floor name">
                                        <input type="number" name="level" value="{{ $floor->level }}" placeholder="Level" aria-label="Level" style="max-width:5rem">
                                        <input type="hidden" name="status" value="{{ $floor->status }}">
                                        <button class="btn btn-sm btn-accent">Save</button>
                                    </form>
                                    @include('tenant.partials.delete-btn', ['type' => 'floor', 'id' => $floor->id])
                                </div>
                            @endforeach
                            <form method="POST" action="{{ route('structure.store', ['type' => 'floor']) }}" class="form-row form-row--inline">
                                @csrf
                                <input type="hidden" name="building_id" value="{{ $building->id }}">
                                <input type="text" name="name" placeholder="New floor name" required aria-label="New floor name">
                                <input type="number" name="level" value="0" aria-label="Level" style="max-width:5rem">
                                <input type="hidden" name="status" value="active">
                                <button class="btn btn-sm"><x-icon name="plus" size="14"/> Add floor</button>
                            </form>
                        </div>
                    @empty
                        <p class="muted small">No buildings yet.</p>
                    @endforelse
                    <form method="POST" action="{{ route('structure.store', ['type' => 'building']) }}" class="form-row form-row--inline">
                        @csrf
                        <input type="hidden" name="property_id" value="{{ $property->id }}">
                        <input type="text" name="name" placeholder="New building name" required aria-label="New building name">
                        <input type="text" name="code" placeholder="Code" aria-label="Code">
                        <input type="hidden" name="status" value="active">
                        <button class="btn btn-sm"><x-icon name="plus" size="14"/> Add building</button>
                    </form>
                </div>

                {{-- Outlets & stations --}}
                <div class="nested__group">
                    <h3>Outlets &amp; stations</h3>
                    @foreach ($property->outlets as $outlet)
                        @include('tenant.partials.outlet', ['outlet' => $outlet, 'property' => $property, 'stationTypes' => $stationTypes])
                    @endforeach
                    <form method="POST" action="{{ route('structure.store', ['type' => 'outlet']) }}" class="form-row form-row--inline">
                        @csrf
                        <input type="hidden" name="property_id" value="{{ $property->id }}">
                        <input type="text" name="name" placeholder="New outlet name" required aria-label="New outlet name">
                        <select name="type" aria-label="Type"><option value="restaurant">Restaurant</option><option value="bar">Bar</option><option value="cafe">Café</option><option value="counter">Counter</option></select>
                        <input type="hidden" name="status" value="active">
                        <button class="btn btn-sm"><x-icon name="plus" size="14"/> Add outlet</button>
                    </form>
                </div>
            </div>
        @empty
            <p class="muted">No properties yet. Add your first one below.</p>
        @endforelse

        <form method="POST" action="{{ route('structure.store', ['type' => 'property']) }}" class="form-row form-row--inline">
            @csrf
            <input type="text" name="name" placeholder="New property name" required aria-label="New property name">
            <input type="text" name="timezone" placeholder="Timezone (optional)" aria-label="Timezone">
            <input type="hidden" name="status" value="active">
            <button class="btn btn-accent"><x-icon name="plus" size="14"/> Add property</button>
        </form>
    </div>

    {{-- Standalone outlets (no property). --}}
    @if ($orphans->isNotEmpty())
        <div class="card stack">
            <h2>Standalone outlets</h2>
            @foreach ($orphans as $outlet)
                @include('tenant.partials.outlet', ['outlet' => $outlet, 'property' => null, 'stationTypes' => $stationTypes])
            @endforeach
        </div>
    @endif

    {{-- Departments. --}}
    <div class="card stack">
        <h2>Departments</h2>
        @forelse ($depts as $dept)
            <div class="form-row form-row--inline">
                <form method="POST" action="{{ route('structure.update', ['type' => 'department', 'id' => $dept->id]) }}" class="form-row form-row--inline inline-form">
                    @csrf @method('PUT')
                    <input type="text" name="name" value="{{ $dept->name }}" required aria-label="Department name">
                    <input type="text" name="code" value="{{ $dept->code }}" placeholder="Code" aria-label="Code">
                    <select name="status" aria-label="Status"><option value="active" @selected($dept->status==='active')>Active</option><option value="inactive" @selected($dept->status==='inactive')>Inactive</option></select>
                    <button class="btn btn-sm btn-accent">Save</button>
                </form>
                @include('tenant.partials.delete-btn', ['type' => 'department', 'id' => $dept->id])
            </div>
        @empty
            <p class="muted small">No departments yet.</p>
        @endforelse
        <form method="POST" action="{{ route('structure.store', ['type' => 'department']) }}" class="form-row form-row--inline">
            @csrf
            <input type="text" name="name" placeholder="New department name" required aria-label="New department name">
            <input type="text" name="code" placeholder="Code" aria-label="Code">
            <input type="hidden" name="status" value="active">
            <button class="btn btn-sm"><x-icon name="plus" size="14"/> Add department</button>
        </form>
    </div>
@endsection
