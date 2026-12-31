@extends('layouts.app')
@section('layout', 'plain')
@section('title', 'Track order '.$order->reference.' — '.$tenant->name)
@section('content')
    <div class="card">
        <h1>Order tracking</h1>
        <p class="muted">{{ $tenant->name }} · {{ $order->reference }}</p>
        <p><strong>Status:</strong> {{ str_replace('_', ' ', $order->status) }}</p>
    </div>

    <div class="card">
        <h2>Progress</h2>
        <table>
            <tr><th>When</th><th>Status</th></tr>
            @forelse ($events as $e)
                <tr>
                    <td class="muted">{{ $e->occurred_at?->format('Y-m-d H:i') }}</td>
                    <td>{{ str_replace('_', ' ', $e->status) }}@if ($e->note) <span class="muted">· {{ $e->note }}</span>@endif</td>
                </tr>
            @empty
                <tr><td colspan="2" class="muted">No updates yet.</td></tr>
            @endforelse
        </table>
    </div>
@endsection
