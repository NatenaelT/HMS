@extends('layouts.app')
@section('title', 'Add-ons')

@section('content')
    <div class="page-head">
        <div>
            <h1>Add-ons</h1>
            <p class="muted">Extra capacity and optional modules for your subscription.</p>
        </div>
    </div>

    @if (session('status'))
        <div class="alert alert--ok">{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div class="alert alert--warn">{{ $errors->first() }}</div>
    @endif

    @unless ($subscription && $subscription->isEntitled())
        <div class="card"><p class="muted">You need an active subscription before purchasing add-ons.
            <a href="{{ route('billing.index') }}">Go to subscription</a>.</p></div>
    @endunless

    <div class="card stack">
        <h2>Your add-ons</h2>
        @forelse ($myAddons as $ta)
            <div class="row between" style="align-items:flex-start;border-bottom:1px solid var(--line);padding:10px 0">
                <div>
                    <div style="font-weight:600">{{ $ta->addon->name }}
                        <span class="badge {{ $ta->isActive() ? 'badge--ok' : 'badge--warn' }}">{{ str_replace('_', ' ', $ta->state) }}</span>
                    </div>
                    <p class="muted" style="margin:4px 0 0">
                        Qty {{ $ta->quantity }} ·
                        {{ number_format($ta->unit_price_minor / 100, 2) }} {{ $ta->currency }} / {{ str_replace('_', ' ', $ta->billing_frequency) }}
                        @if ($ta->current_period_end) · renews {{ $ta->current_period_end->format('M j, Y') }}@endif
                    </p>
                </div>
                @if ($canManage && $ta->isActive())
                    <div class="row" style="gap:6px;flex-wrap:wrap">
                        <form method="POST" action="{{ route('addons.quantity', $ta) }}" class="row" style="gap:4px">
                            @csrf
                            <input type="number" name="quantity" min="1" max="999" value="{{ $ta->quantity }}" style="width:70px">
                            <button class="btn btn--sm" type="submit">Update</button>
                        </form>
                        @if ($ta->billing_frequency !== 'one_time')
                            <form method="POST" action="{{ route('addons.renew', $ta) }}">@csrf<button class="btn btn--sm" type="submit">Renew</button></form>
                        @endif
                        <form method="POST" action="{{ route('addons.cancel', $ta) }}" onsubmit="return confirm('Cancel this add-on? Its capacity or module will stop immediately.')">
                            @csrf<button class="btn btn--sm btn--danger" type="submit">Cancel</button>
                        </form>
                    </div>
                @endif
            </div>
        @empty
            <p class="muted">You have no add-ons yet.</p>
        @endforelse
    </div>

    <div class="card stack">
        <h2>Available add-ons</h2>
        @forelse ($available as $addon)
            <div class="row between" style="align-items:flex-start;border-bottom:1px solid var(--line);padding:10px 0">
                <div>
                    <div style="font-weight:600">{{ $addon->name }}</div>
                    <p class="muted" style="margin:4px 0 0">
                        {{ $addon->description }}
                        <br>{{ number_format($addon->price_minor / 100, 2) }} {{ $addon->currency }}
                        @if ($addon->unit) / {{ $addon->unit }}@endif · {{ str_replace('_', ' ', $addon->billing_frequency) }}
                    </p>
                </div>
                @if ($canManage && $subscription && $subscription->isEntitled())
                    <form method="POST" action="{{ route('addons.purchase') }}" class="row" style="gap:6px">
                        @csrf
                        <input type="hidden" name="addon_id" value="{{ $addon->id }}">
                        <input type="number" name="quantity" min="1" max="999" value="{{ $addon->default_quantity ?: 1 }}" style="width:70px">
                        <button class="btn btn--primary btn--sm" type="submit">Buy</button>
                    </form>
                @endif
            </div>
        @empty
            <p class="muted">No add-ons are available for your package.</p>
        @endforelse
    </div>
@endsection
