@extends('layouts.app')
@section('title', 'Platform · Provisioning')

@php
    $stateBadge = [
        'completed' => 'badge--ok', 'processing' => 'badge--info',
        'pending' => 'badge--muted', 'failed' => 'badge--err', 'retry_required' => 'badge--warn',
    ];
@endphp

@section('content')
    <div class="page-head">
        <div>
            <h1>Tenant provisioning</h1>
            <p class="muted">Guided, idempotent provisioning runs. Retrying never duplicates a tenant.</p>
        </div>
        <a class="btn btn-accent" href="{{ route('platform.provisioning.create') }}"><x-icon name="plus" size="16"/> Provision tenant</a>
    </div>

    <x-help area="platform.provisioning" />

    <div class="card stack">
        <div class="table-wrap">
            <table>
                <thead><tr><th>Business</th><th>Subdomain</th><th>State</th><th>Steps</th><th>Tenant</th><th></th></tr></thead>
                <tbody>
                @forelse ($runs as $run)
                    <tr>
                        <td><strong>{{ $run->business_name }}</strong><div class="muted small">{{ $run->created_at?->diffForHumans() }}</div></td>
                        <td class="small">{{ $run->slug }}</td>
                        <td><span class="badge {{ $stateBadge[$run->state] ?? 'badge--muted' }}">{{ ucfirst(str_replace('_', ' ', $run->state)) }}</span>@if($run->error)<div class="muted small">{{ $run->error }}</div>@endif</td>
                        <td class="small muted">
                            @if ($run->steps)
                                {{ collect($run->steps)->filter(fn ($s) => $s === 'ok')->count() }}/{{ count($run->steps) }} ok
                            @else — @endif
                        </td>
                        <td>@if ($run->tenant)<a href="{{ route('platform.tenants.show', $run->tenant) }}">{{ $run->tenant->name }}</a>@else <span class="muted">—</span>@endif</td>
                        <td class="num">
                            @if (! $run->isComplete())
                                <form method="POST" action="{{ route('platform.provisioning.retry', $run) }}">@csrf<button class="btn btn-ghost btn-sm" type="submit">Retry</button></form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6"><div class="empty"><div class="empty__icon"><x-icon name="sparkle" size="30"/></div><h2>No provisioning runs</h2><p class="muted">Provision your first tenant.</p></div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
