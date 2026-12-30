@extends('layouts.app')
@section('title', 'Sales CRM')

@section('content')
    <div class="page-head">
        <div>
            <h1>Sales CRM</h1>
            <p class="muted">Betanor's commercial pipeline — leads, opportunities, quotations and contracts.</p>
        </div>
    </div>

    @if (session('status'))<div class="alert alert--ok">{{ session('status') }}</div>@endif
    @if ($errors->any())<div class="alert alert--warn">{{ $errors->first() }}</div>@endif

    <div class="card stack">
        <h2>Pipeline</h2>
        @forelse ($opportunities as $opp)
            <div class="row between" style="border-bottom:1px solid var(--line);padding:10px 0">
                <div>
                    <a href="{{ route('platform.sales.opportunity', $opp) }}" style="font-weight:600">{{ $opp->name }}</a>
                    <p class="muted" style="margin:4px 0 0">
                        {{ $opp->lead->company_name }} ·
                        {{ number_format($opp->estimated_value_minor / 100, 2) }} {{ $opp->currency }}
                        @if ($opp->isConverted()) · <span class="badge badge--ok">tenant: {{ $opp->tenant->name }}</span>@endif
                    </p>
                </div>
                <span class="badge">{{ $opp->stage }}</span>
            </div>
        @empty
            <p class="muted">No open opportunities.</p>
        @endforelse
    </div>

    <div class="card stack">
        <h2>Leads</h2>
        @if ($canManage)
            <form method="POST" action="{{ route('platform.sales.leads.store') }}" class="stack" style="gap:6px;max-width:520px">
                @csrf
                <input type="text" name="company_name" placeholder="Company name" required>
                <div class="row" style="gap:6px">
                    <input type="text" name="contact_name" placeholder="Contact">
                    <input type="email" name="email" placeholder="Email">
                </div>
                <div class="row" style="gap:6px">
                    <input type="text" name="industry" placeholder="Industry">
                    <input type="text" name="source" placeholder="Source">
                </div>
                <button class="btn btn--primary btn--sm" type="submit">Capture lead</button>
            </form>
        @endif

        @foreach ($leads as $lead)
            <div class="row between" style="border-bottom:1px solid var(--line);padding:8px 0">
                <div>
                    <strong>{{ $lead->company_name }}</strong>
                    <span class="muted">{{ $lead->contact_name }} {{ $lead->email }}</span>
                    <span class="badge">{{ $lead->status }}</span>
                </div>
                @if ($canManage)
                    <div class="row" style="gap:6px">
                        @if ($lead->status === 'new' || $lead->status === 'contacted')
                            <form method="POST" action="{{ route('platform.sales.leads.qualify', $lead) }}">@csrf<button class="btn btn--sm" type="submit">Qualify</button></form>
                        @endif
                        @if ($lead->status === 'qualified')
                            <form method="POST" action="{{ route('platform.sales.leads.opportunity', $lead) }}" class="row" style="gap:4px">
                                @csrf
                                <input type="number" name="estimated_value_minor" placeholder="Est. (minor)" style="width:120px">
                                <button class="btn btn--sm btn--primary" type="submit">Open opportunity</button>
                            </form>
                        @endif
                    </div>
                @endif
            </div>
        @endforeach
    </div>
@endsection
