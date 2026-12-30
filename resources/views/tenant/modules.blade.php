@extends('layouts.app')
@section('title', 'My modules')

@php
    $statusMeta = [
        'active' => ['badge--ok', 'Active', 'Enabled on your plan and ready to use.'],
        'included_pending' => ['badge--info', 'Coming soon', 'Included in your plan — being rolled out.'],
        'optional' => ['badge--warn', 'Add-on available', 'Not in your plan, but you can add it on.'],
        'upgrade_required' => ['badge--muted', 'Upgrade required', 'Available on a higher plan.'],
        'roadmap' => ['badge--muted', 'On the roadmap', 'Planned — not yet available.'],
    ];
    $c = $center['counts'];
@endphp

@section('content')
    <div class="card card--hero">
        <h1>My modules</h1>
        <p class="muted">What {{ $tenant->name }} can do with Betanor today, and what you can unlock. Your plan decides which modules are switched on — contact your account manager to add more.</p>
    </div>

    <x-help area="tenant.modules" />

    @unless ($center['has_subscription'])
        <div class="alert alert--info">You don’t have an active subscription yet, so no modules are enabled. Talk to your account manager to get started.</div>
    @endunless

    <div class="grid grid--3">
        <div class="card stat"><span class="stat__label">Active</span><span class="stat__value">{{ $c['active'] }}</span></div>
        <div class="card stat"><span class="stat__label">Coming soon</span><span class="stat__value">{{ $c['included_pending'] }}</span></div>
        <div class="card stat"><span class="stat__label">Available to add</span><span class="stat__value">{{ $c['optional'] + $c['upgrade_required'] }}</span></div>
    </div>

    @foreach ($categories as $key => $label)
        @php $rows = $center['groups'][$key] ?? collect(); @endphp
        @continue($rows->isEmpty())
        <div class="card stack">
            <h2>{{ $label }} <span class="muted">({{ $rows->count() }})</span></h2>
            <div class="table-wrap">
                <table>
                    <thead>
                        <tr><th>Module</th><th>Amharic</th><th>Status</th><th class="num">Add-on</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $row)
                            @php [$badge, $title, $hint] = $statusMeta[$row['status']]; $m = $row['module']; @endphp
                            <tr>
                                <td>
                                    <strong>{{ $m->name_en }}</strong>
                                    <div class="muted small">{{ $hint }}</div>
                                </td>
                                <td dir="auto">{{ $m->name_am }}</td>
                                <td>@if ($row['locked'])🔒 @endif<span class="badge {{ $badge }}">{{ $title }}</span></td>
                                <td class="num">
                                    @if ($row['status'] === 'optional' && $m->addon_price_minor)
                                        {{ number_format($m->addon_price_minor / 100, 2) }} {{ $m->currency }}/mo
                                    @else
                                        <span class="muted">—</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endforeach
@endsection
