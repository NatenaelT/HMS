{{-- One outlet row with its stations. Expects $outlet, $property (nullable), $stationTypes. --}}
<div class="nested__row">
    <div class="form-row form-row--inline">
        <form method="POST" action="{{ route('structure.update', ['type' => 'outlet', 'id' => $outlet->id]) }}" class="form-row form-row--inline inline-form">
            @csrf @method('PUT')
            <input type="hidden" name="property_id" value="{{ $property?->id }}">
            <span class="badge badge--muted">Outlet</span>
            <input type="text" name="name" value="{{ $outlet->name }}" required aria-label="Outlet name">
            <select name="type" aria-label="Type">
                @foreach (['restaurant' => 'Restaurant', 'bar' => 'Bar', 'cafe' => 'Café', 'counter' => 'Counter'] as $k => $label)
                    <option value="{{ $k }}" @selected($outlet->type === $k)>{{ $label }}</option>
                @endforeach
            </select>
            <select name="status" aria-label="Status"><option value="active" @selected($outlet->status==='active')>Active</option><option value="inactive" @selected($outlet->status==='inactive')>Inactive</option></select>
            <button class="btn btn-sm btn-accent">Save</button>
        </form>
        @include('tenant.partials.delete-btn', ['type' => 'outlet', 'id' => $outlet->id])
    </div>
    <div class="nested__group">
        @foreach ($outlet->stations as $station)
            <div class="form-row form-row--inline">
                <form method="POST" action="{{ route('structure.update', ['type' => 'station', 'id' => $station->id]) }}" class="form-row form-row--inline inline-form">
                    @csrf @method('PUT')
                    <input type="hidden" name="outlet_id" value="{{ $outlet->id }}">
                    <span class="badge badge--info">Station</span>
                    <input type="text" name="name" value="{{ $station->name }}" required aria-label="Station name">
                    <select name="type" aria-label="Station type">
                        @foreach ($stationTypes as $k => $label)
                            <option value="{{ $k }}" @selected($station->type === $k)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <button class="btn btn-sm btn-accent">Save</button>
                </form>
                @include('tenant.partials.delete-btn', ['type' => 'station', 'id' => $station->id])
            </div>
        @endforeach
        <form method="POST" action="{{ route('structure.store', ['type' => 'station']) }}" class="form-row form-row--inline">
            @csrf
            <input type="hidden" name="outlet_id" value="{{ $outlet->id }}">
            <input type="text" name="name" placeholder="New station name" required aria-label="New station name">
            <select name="type" aria-label="Station type">
                @foreach ($stationTypes as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach
            </select>
            <input type="hidden" name="status" value="active">
            <button class="btn btn-sm"><x-icon name="plus" size="14"/> Add station</button>
        </form>
    </div>
</div>
