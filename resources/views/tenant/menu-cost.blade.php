@extends('layouts.app')
@section('title', 'Food cost — '.$tenant->name)
@section('content')
    @php($fmt = fn ($m) => number_format($m / 100, 2))
    @php($pct = fn ($bps) => number_format($bps / 100, 1).'%')
    <div class="card">
        <h1>Food cost &amp; profitability</h1>
        <p class="muted">{{ $tenant->name }} · estimated from configured recipe costs — not actual accounting profitability</p>
    </div>

    <div class="card">
        <h2>By product</h2>
        <table>
            <tr><th>Item</th><th>Category</th><th>Sell</th><th>Food cost</th><th>Prep</th><th>Gross profit</th><th>Margin</th><th>Food cost %</th></tr>
            @forelse ($rows as $r)
                <tr>
                    <td>{{ $r['name'] }}</td>
                    <td class="muted">{{ $r['category_name'] }}</td>
                    <td>{{ $fmt($r['selling_price_minor']) }}</td>
                    <td>{{ $r['has_recipe'] ? $fmt($r['food_cost_minor']) : '—' }}</td>
                    <td class="muted">{{ $fmt($r['prep_cost_minor']) }}</td>
                    <td>{{ $fmt($r['gross_profit_minor']) }}</td>
                    <td class="muted">{{ $pct($r['margin_bps']) }}</td>
                    <td class="muted">{{ $r['has_recipe'] ? $pct($r['food_cost_bps']) : '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="8" class="muted">No menu items yet.</td></tr>
            @endforelse
        </table>
    </div>

    @if (! empty($categories))
        <div class="card">
            <h2>By category (items with a recipe)</h2>
            <table>
                <tr><th>Category</th><th>Items</th><th>Selling</th><th>Cost</th><th>Food cost %</th></tr>
                @foreach ($categories as $c)
                    <tr>
                        <td>{{ $c['category']->name }}</td>
                        <td class="muted">{{ $c['items'] }}</td>
                        <td>{{ $fmt($c['selling_price_minor']) }}</td>
                        <td>{{ $fmt($c['total_cost_minor']) }}</td>
                        <td class="muted">{{ $pct($c['food_cost_bps']) }}</td>
                    </tr>
                @endforeach
            </table>
        </div>
    @endif
@endsection
