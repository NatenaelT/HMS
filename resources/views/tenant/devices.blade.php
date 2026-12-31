@extends('layouts.app')
@section('title', 'Devices — '.$tenant->name)
@section('content')
    <div class="card">
        <h1>POS &amp; edge devices</h1>
        <p class="muted">{{ $tenant->name }} · enrolled devices and entitlement leases.</p>
        @if (session('status'))
            <p class="notice">{{ session('status') }}</p>
        @endif
        @error('device')
            <p class="error">{{ $message }}</p>
        @enderror
    </div>

    <div class="card">
        <h2>Enroll a device</h2>
        <form class="inline" method="POST" action="{{ route('devices.store') }}">
            @csrf
            <input type="text" name="name" placeholder="Device name" maxlength="120" required>
            <select name="type">
                @foreach ($types as $t)
                    <option value="{{ $t }}">{{ ucfirst($t) }}</option>
                @endforeach
            </select>
            <button type="submit">Enroll</button>
        </form>
        <p class="muted">The on-premise edge software and hardware pairing are a separate effort; this registers the device and issues signed entitlement leases from the cloud.</p>
    </div>

    <div class="card">
        <h2>Registered devices</h2>
        <table>
            <tr><th>Name</th><th>Type</th><th>Status</th><th>Sync state</th><th>Last seen</th><th></th></tr>
            @forelse ($devices as $d)
                <tr>
                    <td>{{ $d->name }}</td>
                    <td class="muted">{{ $d->type }}</td>
                    <td>{{ $d->status }}</td>
                    <td class="muted">{{ str_replace('_', ' ', $d->sync_state) }}</td>
                    <td class="muted">{{ $d->last_seen_at?->diffForHumans() ?? '—' }}</td>
                    <td>
                        @if ($d->status === 'active')
                            <form class="inline" method="POST" action="{{ route('devices.lease', $d) }}">@csrf<button type="submit">Issue lease</button></form>
                            <form class="inline" method="POST" action="{{ route('devices.revoke', $d) }}">@csrf<button type="submit" class="danger">Revoke</button></form>
                        @else
                            <span class="muted">revoked</span>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="muted">No devices enrolled.</td></tr>
            @endforelse
        </table>
    </div>
@endsection
