@extends('layouts.app')
@section('title', 'Payment result')

@section('content')
    <div class="page-head"><div><h1>Payment result</h1></div></div>

    <div class="card stack" style="max-width:560px">
        @if ($paid)
            <div class="alert alert--ok"><x-icon name="check" size="18"/> Your payment was verified and your subscription is now active.</div>
        @elseif ($attempt && $attempt->status === 'pending')
            <div class="alert alert--warn"><x-icon name="clock" size="18"/> Your payment is still being confirmed. We verify every payment directly with the provider — this page will reflect the result once it's confirmed.</div>
        @elseif ($attempt && in_array($attempt->status, ['failed']))
            <div class="alert alert--err"><x-icon name="help" size="18"/> This payment could not be verified. No charge was applied to your subscription.</div>
        @else
            <div class="alert alert--info"><x-icon name="help" size="18"/> We couldn't find that payment. If you just paid, give it a moment and refresh.</div>
        @endif

        @if ($invoice)
            <dl class="deflist">
                <dt>Invoice</dt><dd><code>{{ $invoice->invoice_no }}</code></dd>
                <dt>Amount</dt><dd class="mono">{{ number_format($invoice->amount_minor / 100, 2) }} {{ $invoice->currency }}</dd>
                <dt>Status</dt><dd>{{ ucfirst($invoice->status) }}</dd>
            </dl>
        @endif

        <div class="btn-row">
            <a class="btn" href="{{ route('billing.index') }}"><x-icon name="arrow-left" size="15"/> Back to subscription</a>
        </div>
    </div>
@endsection
