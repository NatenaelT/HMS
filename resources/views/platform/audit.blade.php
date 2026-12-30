@extends('layouts.app')
@section('title', 'Platform · Audit logs')

@section('content')
    <div class="page-head">
        <div>
            <h1>Audit logs</h1>
            <p class="muted">Append-only record of administrative actions. Cannot be edited or deleted.</p>
        </div>
    </div>

    <form method="GET" action="{{ route('platform.audit') }}" class="card stack">
        <div class="form-row">
            <div class="field">
                <label for="action">Action</label>
                <input type="text" id="action" name="action" value="{{ $filters['action'] ?? '' }}" placeholder="platform.package">
            </div>
            <div class="field">
                <label for="tenant_id">Tenant</label>
                <select id="tenant_id" name="tenant_id">
                    <option value="">All tenants</option>
                    @foreach ($tenants as $t)
                        <option value="{{ $t->id }}" @selected(($filters['tenant_id'] ?? null) == $t->id)>{{ $t->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="field">
                <label for="from">From</label>
                <input type="date" id="from" name="from" value="{{ $filters['from'] ?? '' }}">
            </div>
            <div class="field">
                <label for="to">To</label>
                <input type="date" id="to" name="to" value="{{ $filters['to'] ?? '' }}">
            </div>
        </div>
        <div class="btn-row">
            <button type="submit" class="btn btn-accent">Filter</button>
            <a class="btn btn-ghost" href="{{ route('platform.audit') }}">Reset</a>
        </div>
    </form>

    <div class="card stack">
        <div class="table-wrap">
            <table>
                <thead><tr><th>When</th><th>Actor</th><th>Action</th><th>Resource</th><th>Tenant</th><th>Reason</th></tr></thead>
                <tbody>
                @forelse ($events as $event)
                    <tr>
                        <td class="muted small">{{ $event->occurred_at?->format('Y-m-d H:i') }}</td>
                        <td>{{ $event->actor?->name ?? 'System' }}</td>
                        <td><code>{{ $event->action }}</code></td>
                        <td class="muted small">{{ $event->resource_type }}{{ $event->resource_id ? ' #'.$event->resource_id : '' }}</td>
                        <td class="muted small">{{ $event->tenant_id ?? '—' }}</td>
                        <td class="muted small">{{ $event->reason ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="muted">No audit events match.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        {{ $events->links() }}
    </div>
@endsection
