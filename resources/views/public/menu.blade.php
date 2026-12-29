@extends('layouts.app')
@section('layout', 'plain')
@section('title', $outlet->name.' menu — '.$tenant->name)
@section('content')
    <div class="card">
        <h1>{{ $outlet->name }}</h1>
        <p class="muted">{{ $tenant->name }} · digital menu</p>
    </div>

    @forelse ($menu as $categoryName => $items)
        <div class="card">
            <h2>{{ $categoryName }}</h2>
            <table>
                @foreach ($items as $item)
                    <tr>
                        <td>{{ $item->name }}@if ($item->variants->isNotEmpty())<span class="muted"> · {{ $item->variants->pluck('name')->join(', ') }}</span>@endif</td>
                        <td style="text-align:right">{{ number_format($item->base_price_minor / 100, 2) }} {{ $tenant->currency }}</td>
                    </tr>
                @endforeach
            </table>
        </div>
    @empty
        <div class="card"><p class="muted">No items available right now.</p></div>
    @endforelse
@endsection
