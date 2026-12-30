@extends('layouts.app')
@section('title', $opportunity->name)

@section('content')
    <div class="page-head">
        <div>
            <h1>{{ $opportunity->name }}</h1>
            <p class="muted">{{ $opportunity->lead->company_name }} · stage <span class="badge">{{ $opportunity->stage }}</span></p>
        </div>
        <a class="btn btn--sm" href="{{ route('platform.sales') }}">Back to pipeline</a>
    </div>

    @if (session('status'))<div class="alert alert--ok">{{ session('status') }}</div>@endif
    @if ($errors->any())<div class="alert alert--warn">{{ $errors->first() }}</div>@endif

    <div class="card stack">
        <h2>Stage</h2>
        @if ($opportunity->isConverted())
            <p class="muted">Converted to tenant <strong>{{ $opportunity->tenant->name }}</strong>.</p>
        @elseif ($canManage && ! in_array($opportunity->stage, ['won', 'lost']))
            <form method="POST" action="{{ route('platform.sales.advance', $opportunity) }}" class="row" style="gap:6px">
                @csrf
                <select name="stage">
                    @foreach ($stages ?? ['quotation','negotiation','won','lost'] as $s)
                        <option value="{{ $s }}">{{ $s }}</option>
                    @endforeach
                </select>
                <input type="text" name="lost_reason" placeholder="Lost reason (if lost)">
                <button class="btn btn--sm btn--primary" type="submit">Update stage</button>
            </form>
        @endif

        @if ($canManage && $opportunity->isWon() && ! $opportunity->isConverted())
            <form method="POST" action="{{ route('platform.sales.convert', $opportunity) }}" class="row" style="gap:6px;margin-top:8px">
                @csrf
                <input type="text" name="slug" placeholder="tenant-slug">
                <input type="email" name="owner_email" placeholder="Owner email">
                <button class="btn btn--sm btn--primary" type="submit">Convert to tenant</button>
            </form>
        @endif
    </div>

    <div class="card stack">
        <h2>Quotations</h2>
        @forelse ($opportunity->quotations as $q)
            <div class="row between" style="border-bottom:1px solid var(--line);padding:8px 0">
                <div>{{ $q->reference }} · {{ number_format($q->total_minor / 100, 2) }} {{ $q->currency }}
                    <span class="badge">{{ $q->status }}</span></div>
                @if ($canManage)
                    <div class="row" style="gap:6px">
                        @if ($q->status === 'draft')
                            <form method="POST" action="{{ route('platform.sales.quotations.send', $q) }}">@csrf<button class="btn btn--sm" type="submit">Send</button></form>
                        @elseif ($q->status === 'sent')
                            <form method="POST" action="{{ route('platform.sales.quotations.decide', $q) }}">@csrf<input type="hidden" name="accepted" value="1"><button class="btn btn--sm" type="submit">Accept</button></form>
                            <form method="POST" action="{{ route('platform.sales.quotations.decide', $q) }}">@csrf<input type="hidden" name="accepted" value="0"><button class="btn btn--sm" type="submit">Reject</button></form>
                        @endif
                    </div>
                @endif
            </div>
        @empty
            <p class="muted">No quotations yet.</p>
        @endforelse

        @if ($canManage)
            <form method="POST" action="{{ route('platform.sales.quotations.store', $opportunity) }}" class="stack" style="gap:6px;max-width:520px;margin-top:8px">
                @csrf
                <div class="row" style="gap:6px">
                    <input type="text" name="items[0][label]" placeholder="Line label" required>
                    <input type="number" name="items[0][quantity]" placeholder="Qty" value="1" style="width:70px">
                    <input type="number" name="items[0][unit_minor]" placeholder="Unit (minor)" required style="width:140px">
                </div>
                <input type="number" name="discount_minor" placeholder="Discount (minor)" style="width:160px">
                <button class="btn btn--primary btn--sm" type="submit">Add quotation</button>
            </form>
        @endif
    </div>
@endsection
