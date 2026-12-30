@extends('layouts.app')
@section('title', 'Engineering & maintenance — '.$tenant->name)
@section('content')
    <div class="card">
        <h1>Engineering &amp; maintenance</h1>
        <p class="muted">{{ $tenant->name }} · asset register, work orders and preventive service · costs in ETB</p>
        @if (session('status'))<p class="pill">{{ session('status') }}</p>@endif
        @foreach ($errors->all() as $error)<p class="pill" style="background:#fde8e8;color:#9b1c1c">{{ $error }}</p>@endforeach
        <p class="muted" style="margin-top:8px">
            <strong>{{ $openCount }}</strong> open work order(s) · <strong>{{ $dueAssets }}</strong> asset(s) due for service
        </p>
        @if ($canManage)
            <form class="inline" method="POST" action="{{ route('maintenance.preventive.run') }}" style="margin-top:8px">@csrf
                <button type="submit">Generate due preventive orders</button>
            </form>
        @endif
    </div>

    <div class="card">
        <h2>Work orders</h2>
        <form class="inline" method="GET" action="{{ route('maintenance.index') }}" style="margin-bottom:10px">
            <select name="status" onchange="this.form.submit()">
                <option value="">All statuses</option>
                @foreach (['open','assigned','in_progress','on_hold','resolved','closed','cancelled'] as $s)
                    <option value="{{ $s }}" @selected($filterStatus === $s)>{{ str_replace('_',' ',$s) }}</option>
                @endforeach
            </select>
        </form>
        <table>
            <tr><th>Ref</th><th>Title</th><th>Priority</th><th>Category</th><th>Asset</th><th>Assignee</th><th>Status</th>@if ($canManage)<th>Action</th>@endif</tr>
            @forelse ($orders as $order)
                <tr>
                    <td>{{ $order->reference }}</td>
                    <td>{{ $order->title }}<br><span class="muted">{{ $order->location ?? '—' }}</span></td>
                    <td>{{ $order->priority }}</td>
                    <td class="muted">{{ str_replace('_',' ',$order->category) }}</td>
                    <td class="muted">{{ $order->asset?->name ?? '—' }}</td>
                    <td class="muted">{{ $order->assignee?->name ?? 'Unassigned' }}</td>
                    <td>{{ str_replace('_',' ',$order->status) }}</td>
                    @if ($canManage)
                        <td>
                            @php $next = \App\Domain\Maintenance\Models\WorkOrder::TRANSITIONS[$order->status] ?? []; @endphp
                            @if (count($next))
                                <form class="inline" method="POST" action="{{ route('maintenance.orders.transition', $order) }}">@csrf
                                    <select name="status">
                                        @foreach ($next as $to)<option value="{{ $to }}">{{ str_replace('_',' ',$to) }}</option>@endforeach
                                    </select>
                                    <input name="resolution" placeholder="Resolution / note">
                                    <input name="cost" type="number" step="0.01" min="0" placeholder="Cost">
                                    <button type="submit">Update</button>
                                </form>
                                @if ($order->isOpen() && $employees->count())
                                    <form class="inline" method="POST" action="{{ route('maintenance.orders.assign', $order) }}">@csrf
                                        <select name="employee_id">
                                            @foreach ($employees as $e)<option value="{{ $e->id }}">{{ $e->name }}</option>@endforeach
                                        </select>
                                        <button type="submit">Assign</button>
                                    </form>
                                @endif
                            @else
                                <span class="muted">—</span>
                            @endif
                        </td>
                    @endif
                </tr>
            @empty
                <tr><td colspan="{{ $canManage ? 8 : 7 }}" class="muted">No work orders.</td></tr>
            @endforelse
        </table>
        @if ($canManage)
            <form class="inline" method="POST" action="{{ route('maintenance.orders.store') }}" style="margin-top:12px">@csrf
                <input name="title" placeholder="What needs fixing?" required>
                <select name="asset_id"><option value="">No asset</option>@foreach ($assets as $a)<option value="{{ $a->id }}">{{ $a->name }}</option>@endforeach</select>
                <select name="category">@foreach ($categories as $c)<option value="{{ $c }}">{{ $c }}</option>@endforeach</select>
                <select name="priority">@foreach ($priorities as $p)<option value="{{ $p }}" @selected($p==='medium')>{{ $p }}</option>@endforeach</select>
                <input name="location" placeholder="Location">
                <input name="reported_by" placeholder="Reported by">
                <input name="due_at" type="datetime-local">
                <button type="submit">Raise work order</button>
            </form>
        @endif
    </div>

    <div class="card">
        <h2>Asset register</h2>
        <table>
            <tr><th>Asset</th><th>Code</th><th>Category</th><th>Location</th><th>Status</th><th>Next service</th></tr>
            @forelse ($assets as $asset)
                <tr>
                    <td>{{ $asset->name }}</td>
                    <td class="muted">{{ $asset->code ?? '—' }}</td>
                    <td class="muted">{{ $asset->category }}</td>
                    <td class="muted">{{ $asset->location ?? '—' }}</td>
                    <td>{{ str_replace('_',' ',$asset->status) }}</td>
                    <td class="muted">{{ $asset->next_service_on?->toDateString() ?? '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="muted">No assets registered.</td></tr>
            @endforelse
        </table>
        @if ($canManage)
            <form class="inline" method="POST" action="{{ route('maintenance.assets.store') }}" style="margin-top:12px">@csrf
                <input name="name" placeholder="Asset name" required>
                <input name="code" placeholder="Code">
                <select name="category"><option value="equipment">equipment</option><option value="electrical">electrical</option><option value="plumbing">plumbing</option><option value="hvac">hvac</option><option value="structural">structural</option><option value="it">it</option><option value="safety">safety</option><option value="vehicle">vehicle</option><option value="general">general</option></select>
                <input name="location" placeholder="Location">
                <select name="status">@foreach ($assetStatuses as $s)<option value="{{ $s }}">{{ str_replace('_',' ',$s) }}</option>@endforeach</select>
                <input name="service_interval_days" type="number" min="1" placeholder="Service every N days">
                <input name="last_serviced_on" type="date">
                <button type="submit">Register asset</button>
            </form>
        @endif
    </div>
@endsection
