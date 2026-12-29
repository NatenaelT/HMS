@extends('layouts.app')
@section('title', 'CRM — '.$tenant->name)
@section('content')
    <div class="card">
        <h1>Guests, loyalty &amp; events</h1>
        <p class="muted">{{ $tenant->name }} · profiles, loyalty ledger, feedback and venue bookings</p>
        @if (session('status'))<p class="pill">{{ session('status') }}</p>@endif
        @foreach ($errors->all() as $error)<p class="pill" style="background:#fde8e8;color:#9b1c1c">{{ $error }}</p>@endforeach
    </div>

    <div class="card">
        <h2>Guest profiles</h2>
        <table>
            <tr><th>Name</th><th>Contact</th><th>Consent</th><th>Loyalty</th></tr>
            @forelse ($customers as $customer)
                <tr>
                    <td>{{ $customer->name }}</td>
                    <td class="muted">{{ $customer->email ?? $customer->phone ?? '—' }}</td>
                    <td>
                        <span class="pill">{{ $customer->consent_marketing ? 'marketing' : 'no marketing' }}</span>
                        <span class="pill">{{ $customer->consent_service ? 'service' : 'no service' }}</span>
                    </td>
                    <td>{{ number_format($balances[$customer->id] ?? 0) }} pts</td>
                </tr>
            @empty
                <tr><td colspan="4" class="muted">No guests yet.</td></tr>
            @endforelse
        </table>
        <form class="inline" method="POST" action="{{ route('crm.customers.store') }}" style="margin-top:12px">@csrf
            <input name="name" placeholder="Full name" required>
            <input name="email" placeholder="Email" type="email">
            <input name="phone" placeholder="Phone">
            <label><input type="checkbox" name="consent_marketing" value="1"> Marketing</label>
            <button type="submit">Add guest</button>
        </form>
    </div>

    <div class="card">
        <h2>Merge duplicates</h2>
        <p class="muted">Re-points loyalty, feedback and events onto the surviving profile and records an audit entry.</p>
        <form class="inline" method="POST" action="{{ route('crm.customers.merge') }}">@csrf
            <input name="primary_id" placeholder="Keep (ID)" type="number" required>
            <input name="duplicate_id" placeholder="Merge away (ID)" type="number" required>
            <input name="reason" placeholder="Reason">
            <button type="submit">Merge</button>
        </form>
    </div>

    <div class="card">
        <h2>Coupons</h2>
        <table>
            <tr><th>Code</th><th>Kind</th><th>Value</th><th>Used</th><th>Expires</th></tr>
            @forelse ($coupons as $coupon)
                <tr>
                    <td>{{ $coupon->code }}</td>
                    <td>{{ $coupon->kind }}</td>
                    <td>{{ $coupon->kind === 'percent' ? ($coupon->value / 100).'%' : number_format($coupon->value / 100, 2) }}</td>
                    <td>{{ $coupon->times_redeemed }}{{ $coupon->max_redemptions ? '/'.$coupon->max_redemptions : '' }}</td>
                    <td class="muted">{{ $coupon->expires_on?->toDateString() ?? '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="5" class="muted">No coupons.</td></tr>
            @endforelse
        </table>
    </div>

    <div class="card">
        <h2>Feedback</h2>
        <table>
            <tr><th>Kind</th><th>Rating</th><th>Subject</th><th>Status</th></tr>
            @forelse ($feedback as $item)
                <tr>
                    <td>{{ $item->kind }}</td>
                    <td>{{ $item->rating ? $item->rating.'/5' : '—' }}</td>
                    <td>{{ $item->subject ?? '—' }}</td>
                    <td><span class="pill">{{ $item->status }}</span></td>
                </tr>
            @empty
                <tr><td colspan="4" class="muted">No feedback logged.</td></tr>
            @endforelse
        </table>
    </div>

    <div class="card">
        <h2>Guest messages</h2>
        <p class="muted">Delivery runs through a labelled simulator — no real email/SMS is sent. Marketing without consent is suppressed, never sent.</p>
        <table>
            <tr><th>To</th><th>Category</th><th>Subject</th><th>Status</th></tr>
            @forelse ($messages as $message)
                <tr>
                    <td>{{ $message->to_address }}</td>
                    <td>{{ $message->category }}</td>
                    <td>{{ $message->subject ?? '—' }}</td>
                    <td><span class="pill">{{ $message->status }}</span>{{ $message->reason ? ' · '.$message->reason : '' }}</td>
                </tr>
            @empty
                <tr><td colspan="4" class="muted">No messages yet.</td></tr>
            @endforelse
        </table>
    </div>

    @if ($eventsFeature)
        <div class="card">
            <h2>Venues &amp; events</h2>
            <p class="muted">Overlapping bookings for the same venue are rejected.</p>
            <form class="inline" method="POST" action="{{ route('crm.events.book') }}">@csrf
                <select name="venue_id" required>
                    @foreach ($venues as $venue)
                        <option value="{{ $venue->id }}">{{ $venue->name }} (cap {{ $venue->capacity }})</option>
                    @endforeach
                </select>
                <input name="title" placeholder="Event title" required>
                <input name="start_at" type="datetime-local" required>
                <input name="end_at" type="datetime-local" required>
                <input name="guest_count" type="number" placeholder="Guests" min="0">
                <input name="deposit_minor" type="number" placeholder="Deposit (minor)" min="0">
                <button type="submit">Book</button>
            </form>

            <table style="margin-top:12px">
                <tr><th>Event</th><th>When</th><th>Deposit</th><th></th></tr>
                @forelse ($eventBookings as $row)
                    <tr>
                        <td>{{ $row['booking']->title }}</td>
                        <td class="muted">{{ $row['booking']->start_at->format('Y-m-d H:i') }}</td>
                        <td>
                            @if ($row['required'] > 0)
                                {{ number_format($row['paid'] / 100, 2) }} / {{ number_format($row['required'] / 100, 2) }}
                                <span class="pill">{{ $row['status'] }}</span>
                            @else
                                <span class="muted">none</span>
                            @endif
                        </td>
                        <td>
                            @if ($row['required'] > $row['paid'])
                                <form class="inline" method="POST" action="{{ route('crm.events.deposit', $row['booking']) }}">@csrf
                                    <input name="amount_minor" type="number" placeholder="Amount" min="1" required>
                                    <select name="method"><option value="cash">cash</option><option value="card_ref">card</option><option value="mobile">mobile</option><option value="bank">bank</option></select>
                                    <button type="submit">Record deposit</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="muted">No upcoming events.</td></tr>
                @endforelse
            </table>
        </div>
    @endif
@endsection
