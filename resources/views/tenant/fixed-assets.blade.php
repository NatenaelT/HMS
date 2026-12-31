@extends('layouts.app')
@section('title', 'Fixed assets — '.$tenant->name)
@section('content')
    <div class="card">
        <h1>Fixed assets</h1>
        <p class="muted">{{ $tenant->name }} · capital register · straight-line depreciation · ETB</p>
        @if (session('status'))<p class="pill">{{ session('status') }}</p>@endif
        @foreach ($errors->all() as $error)<p class="pill" style="background:#fde8e8;color:#9b1c1c">{{ $error }}</p>@endforeach
        <p class="muted" style="margin-top:8px">
            Active cost <strong>{{ number_format($totals['cost_minor'] / 100, 2) }}</strong>
            · Accumulated depreciation <strong>{{ number_format($totals['accumulated_minor'] / 100, 2) }}</strong>
            · Net book value <strong>{{ number_format($totals['net_book_value_minor'] / 100, 2) }}</strong>
        </p>
    </div>

    <div class="card">
        <h2>Register</h2>
        <table>
            <tr><th>Asset</th><th>Category</th><th>Acquired</th><th>Cost</th><th>Accum. dep.</th><th>NBV</th><th>Status</th>@if ($canManage)<th>Dispose</th>@endif</tr>
            @forelse ($assets as $a)
                <tr>
                    <td>{{ $a->name }}@if ($a->asset_tag)<br><span class="muted">{{ $a->asset_tag }}</span>@endif</td>
                    <td class="muted">{{ $a->category }}</td>
                    <td class="muted">{{ $a->acquired_on->toDateString() }}</td>
                    <td>{{ number_format($a->cost_minor / 100, 2) }}</td>
                    <td>{{ number_format($a->accumulatedDepreciationMinor() / 100, 2) }}</td>
                    <td>{{ number_format($a->netBookValueMinor() / 100, 2) }}</td>
                    <td><x-status :value="$a->status"/>@if ($a->status === "disposed") <span class="muted">· {{ $a->disposed_on?->toDateString() }}</span>@endif</td>
                    @if ($canManage)
                        <td>
                            @if ($a->status === 'active')
                                <form class="inline" method="POST" action="{{ route('assets.dispose', $a) }}">@csrf
                                    <input name="proceeds" type="number" step="0.01" min="0" placeholder="Proceeds" style="width:100px" required>
                                    <input name="disposed_on" type="date" value="{{ now()->toDateString() }}" required>
                                    <button type="submit">Dispose</button>
                                </form>
                            @else
                                <span class="muted">—</span>
                            @endif
                        </td>
                    @endif
                </tr>
            @empty
                <tr><td colspan="{{ $canManage ? 8 : 7 }}" class="muted">No assets yet.</td></tr>
            @endforelse
        </table>

        @if ($canManage)
            <form class="inline" method="POST" action="{{ route('assets.store') }}" style="margin-top:12px">@csrf
                <input name="name" placeholder="Asset name" required>
                <select name="category">@foreach ($categories as $c)<option value="{{ $c }}">{{ $c }}</option>@endforeach</select>
                <input name="asset_tag" placeholder="Tag (optional)" style="width:110px">
                <input name="acquired_on" type="date" value="{{ now()->toDateString() }}" required>
                <input name="cost" type="number" step="0.01" min="0.01" placeholder="Cost" style="width:110px" required>
                <input name="salvage" type="number" step="0.01" min="0" placeholder="Salvage" style="width:110px">
                <input name="useful_life_months" type="number" min="1" placeholder="Life (months)" style="width:120px" required>
                <button type="submit">Register</button>
            </form>
        @endif
    </div>
@endsection
