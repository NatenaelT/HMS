@extends('layouts.app')
@section('title', 'Receipt '.$receipt->number.' — '.$tenant->name)
@section('content')
    @php
        $lang = $r['format']['language'] ?? 'bilingual';
        $width = $r['format']['width'] ?? '80mm';
        $money = fn ($m) => number_format(((int) $m) / 100, 2);
        // Bilingual label helper: show EN, AM, or both per the tenant's format.
        $L = function (string $en, string $am) use ($lang) {
            return match ($lang) {
                'en' => $en,
                'am' => $am,
                default => $en.' / '.$am,
            };
        };
        $paper = $width === 'a4' ? '540px' : ($width === '58mm' ? '240px' : '320px');
    @endphp

    <div class="card" style="max-width:100%;">
        <div style="display:flex;gap:.5rem;flex-wrap:wrap;align-items:center;justify-content:space-between;">
            <h1 style="margin:0;">{{ $L('Receipt', 'ደረሰኝ') }}</h1>
            <div style="display:flex;gap:.5rem;flex-wrap:wrap;">
                <button type="button" onclick="window.print()">{{ $L('Print', 'አትም') }}</button>
                <form class="inline" method="POST" action="{{ route('pos.receipts.reprint', $receipt) }}">@csrf
                    <button type="submit">{{ $L('Reprint copy', 'ቅጂ አትም') }}</button>
                </form>
            </div>
        </div>
        @if (session('status'))<p class="pill">{{ session('status') }}</p>@endif
    </div>

    <div class="card" style="max-width:{{ $paper }};margin-inline:auto;font-family:monospace;">
        @if ($isCopy)
            <p class="pill" style="background:#fef3c7;color:#92400e;text-align:center;">** {{ $L('REPRINT — COPY', 'ድጋሚ ህትመት — ቅጂ') }} **</p>
        @endif

        <div style="text-align:center;line-height:1.4;">
            <strong>{{ $r['business']['name'] ?? $tenant->name }}</strong><br>
            @if (!empty($r['business']['address']))<span class="muted">{{ $r['business']['address'] }}</span><br>@endif
            @if (!empty($r['business']['phone']))<span class="muted">{{ $r['business']['phone'] }}</span><br>@endif
            @if (!empty($r['business']['tax_id']))<span class="muted">{{ $L('TIN', 'የግብር መለያ') }}: {{ $r['business']['tax_id'] }}</span>@endif
        </div>
        <hr>
        <div style="font-size:.85rem;">
            <div>{{ $L('Receipt', 'ደረሰኝ') }}: {{ $receipt->number }}</div>
            @if (!empty($r['outlet']))<div>{{ $L('Outlet', 'ቅርንጫፍ') }}: {{ $r['outlet'] }}</div>@endif
            <div>{{ $L('Order', 'ትዕዛዝ') }}: {{ $r['order_number'] }} ({{ $r['order_type'] }})</div>
            @if (!empty($r['table']))<div>{{ $L('Table', 'ጠረጴዛ') }}: {{ $r['table'] }}</div>@endif
            <div>{{ $L('Cashier', 'ገንዘብ ተቀባይ') }} #{{ $r['cashier_id'] }}@if (!empty($r['waiter_id'])) · {{ $L('Waiter', 'አስተናጋጅ') }} #{{ $r['waiter_id'] }}@endif</div>
            <div class="muted">{{ \Illuminate\Support\Carbon::parse($r['issued_at'])->format('Y-m-d H:i') }}</div>
        </div>
        <hr>
        <table style="width:100%;font-size:.85rem;border:0;">
            @foreach ($r['lines'] as $line)
                <tr style="border:0;">
                    <td style="border:0;padding:.1rem 0;">{{ $line['quantity'] }}× {{ $line['name'] }}</td>
                    <td style="border:0;padding:.1rem 0;text-align:right;">{{ $money($line['line_total_minor']) }}</td>
                </tr>
            @endforeach
        </table>
        <hr>
        <table style="width:100%;font-size:.85rem;border:0;">
            <tr style="border:0;"><td style="border:0;">{{ $L('Subtotal', 'ንዑስ ድምር') }}</td><td style="border:0;text-align:right;">{{ $money($r['subtotal_minor']) }}</td></tr>
            @if (($r['discount_minor'] ?? 0) > 0)<tr style="border:0;"><td style="border:0;">{{ $L('Discount', 'ቅናሽ') }}</td><td style="border:0;text-align:right;">−{{ $money($r['discount_minor']) }}</td></tr>@endif
            @if (($r['service_charge_minor'] ?? 0) > 0)<tr style="border:0;"><td style="border:0;">{{ $L('Service', 'አገልግሎት') }}</td><td style="border:0;text-align:right;">{{ $money($r['service_charge_minor']) }}</td></tr>@endif
            <tr style="border:0;"><td style="border:0;">{{ $L('Tax', 'ግብር') }}</td><td style="border:0;text-align:right;">{{ $money($r['tax_minor']) }}</td></tr>
            <tr style="border:0;"><td style="border:0;"><strong>{{ $L('Total', 'ጠቅላላ') }}</strong></td><td style="border:0;text-align:right;"><strong>{{ $money($r['total_minor']) }}</strong></td></tr>
        </table>
        <hr>
        <div style="font-size:.85rem;">
            @foreach ($r['payments'] as $p)
                <div>{{ $L('Paid', 'ተከፍሏል') }} ({{ $p['method'] }}): {{ $money($p['amount_minor']) }}</div>
            @endforeach
        </div>
        @if (!empty($r['format']['show_qr']) && !empty($r['qr']))
            <hr>
            <div style="text-align:center;">
                <div style="display:inline-block;border:1px solid #cbd5e1;padding:.5rem;border-radius:.4rem;font-size:.7rem;word-break:break-all;">
                    {{ $L('Scan', 'ይቃኙ') }}: {{ $r['qr'] }}
                </div>
            </div>
        @endif
        <p style="text-align:center;margin-top:.6rem;font-size:.8rem;">{{ $r['footer'] ?? '' }}</p>
    </div>
@endsection
