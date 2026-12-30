@extends('layouts.app')
@section('title', 'VIP guests — '.$tenant->name)
@section('content')
    <div class="card">
        <h1>VIP guests</h1>
        <p class="muted">{{ $tenant->name }} · recognition tiers, preferences &amp; arrival alerts</p>
        @if (session('status'))<p class="pill">{{ session('status') }}</p>@endif
        @foreach ($errors->all() as $error)<p class="pill" style="background:#fde8e8;color:#9b1c1c">{{ $error }}</p>@endforeach
    </div>

    @if ($canManage)
        <div class="card">
            <h2>Add a VIP profile</h2>
            <form class="inline" method="POST" action="{{ route('vip.store') }}">@csrf
                <input name="name" placeholder="Guest name" required>
                <input name="email" type="email" placeholder="Email">
                <input name="phone" placeholder="Phone" style="width:120px">
                <select name="tier">@foreach ($tiers as $t)<option value="{{ $t }}">{{ $t }}</option>@endforeach</select>
                <input name="preferences" placeholder="Preferences" style="width:200px">
                <label class="muted"><input type="checkbox" name="alert_on_arrival" value="1" checked> alert on arrival</label>
                <button type="submit">Save</button>
            </form>
        </div>
    @endif

    @forelse ($guests as $g)
        <div class="card">
            <h2>{{ $g->name }} <span class="muted" style="font-size:13px">· {{ $g->tier }}@if ($g->alert_on_arrival) · alert on arrival @endif</span></h2>
            <p class="muted">{{ $g->email ?? '' }} {{ $g->phone ? '· '.$g->phone : '' }}</p>
            @if ($g->preferences)<p><strong>Preferences:</strong> {{ $g->preferences }}</p>@endif

            @if ($g->notes->isNotEmpty())
                <table>
                    <tr><th>When</th><th>Note</th><th>By</th></tr>
                    @foreach ($g->notes->sortByDesc('id') as $n)
                        <tr><td class="muted">{{ $n->created_at?->format('Y-m-d H:i') }}</td><td>{{ $n->body }}</td><td class="muted">{{ $n->author ?? '—' }}</td></tr>
                    @endforeach
                </table>
            @endif

            @if ($canManage)
                <form class="inline" method="POST" action="{{ route('vip.tier', $g) }}" style="margin-top:8px">@csrf
                    <select name="tier">@foreach ($tiers as $t)<option value="{{ $t }}" @selected($t === $g->tier)>{{ $t }}</option>@endforeach</select>
                    <button type="submit">Set tier</button>
                </form>
                <form class="inline" method="POST" action="{{ route('vip.notes.add', $g) }}" style="margin-top:8px">@csrf
                    <input name="body" placeholder="Add a note" style="width:260px" required>
                    <button type="submit">Add note</button>
                </form>
            @endif
        </div>
    @empty
        <div class="card"><p class="muted">No VIP profiles yet.</p></div>
    @endforelse
@endsection
