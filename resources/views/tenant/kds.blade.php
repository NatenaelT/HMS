@extends('layouts.app')
@section('title', 'KDS — '.$tenant->name)
@section('content')
    <div class="page-head">
        <div>
            <h1>Kitchen display</h1>
            <p class="muted">{{ $tenant->name }} · tickets advance New → Accepted → Preparing → Ready → Served</p>
        </div>
    </div>

    @php
        // View-only grouping into a board. No change to data or actions.
        $columns = ['new' => 'New', 'accepted' => 'Accepted', 'preparing' => 'Preparing', 'ready' => 'Ready'];
        $byStatus = collect($tickets)->groupBy('status');
        $advance = ['accepted' => 'Accept', 'preparing' => 'Start', 'ready' => 'Ready', 'served' => 'Served'];
    @endphp

    @if (collect($tickets)->isEmpty())
        <div class="empty"><div class="empty__icon">🍳</div><h2>No active tickets</h2><p>New orders sent from POS appear here.</p></div>
    @else
    <div class="ops-board kds">
        @foreach ($columns as $status => $label)
            @php $items = $byStatus->get($status, collect()); @endphp
            <section class="ops-col" aria-label="{{ $label }}">
                <div class="ops-col__head">
                    <span class="ops-col__title">{{ $label }}</span>
                    <span class="ops-col__count">{{ $items->count() }}</span>
                </div>
                @forelse ($items as $ticket)
                    @php
                        $mins = $ticket->created_at ? (int) $ticket->created_at->diffInMinutes() : null;
                        $urgent = $mins !== null && $mins >= 15;
                        $warn = $mins !== null && $mins >= 8 && ! $urgent;
                    @endphp
                    <article class="ticket {{ $urgent ? 'ticket--urgent' : ($warn ? 'ticket--warn' : '') }}">
                        <div class="ticket__head">
                            <span class="ticket__ref">#{{ $ticket->id }} · {{ optional($ticket->order)->number }}</span>
                            @if ($mins !== null)
                                <span class="ticket__age {{ $urgent ? 'ticket__age--urgent' : '' }}"><x-icon name="clock" size="13"/> {{ $mins }}m</span>
                            @endif
                        </div>
                        <ul class="ticket__lines">
                            @foreach ($ticket->lines as $tl)
                                <li class="ticket__line">
                                    <span class="ticket__qty">{{ optional($tl->orderLine)->quantity }}×</span>
                                    <span>{{ optional($tl->orderLine)->name }}
                                        @if (optional($tl->orderLine)->notes)<span class="ticket__note">— {{ $tl->orderLine->notes }}</span>@endif
                                    </span>
                                </li>
                            @endforeach
                        </ul>
                        <div class="ticket__actions">
                            @foreach ($advance as $to => $alabel)
                                <form method="POST" action="{{ route('kds.advance', $ticket) }}">@csrf
                                    <input type="hidden" name="to" value="{{ $to }}">
                                    <button class="btn-ghost btn-touch" type="submit">{{ $alabel }}</button>
                                </form>
                            @endforeach
                        </div>
                    </article>
                @empty
                    <p class="muted" style="padding:6px 2px;font-size:13px">—</p>
                @endforelse
            </section>
        @endforeach
    </div>
    @endif
@endsection
