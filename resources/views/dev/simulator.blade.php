@extends('layouts.app')
@section('title', 'Chapa Simulator (non-production)')

@section('content')
    <div class="card" style="max-width:480px; margin:40px auto;">
        <h1>Chapa checkout — SIMULATOR</h1>
        <div class="error">This is a non-production simulator. No real payment is processed and no money moves.</div>
        <p class="muted">Transaction reference</p>
        <p><code>{{ $txRef }}</code></p>
        <form method="POST" action="{{ route('sim.chapa.pay') }}">
            @csrf
            <input type="hidden" name="tx_ref" value="{{ $txRef }}">
            <button type="submit">Simulate successful payment</button>
        </form>
    </div>
@endsection
