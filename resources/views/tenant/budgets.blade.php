@extends('layouts.app')
@section('title', 'Budgets — '.$tenant->name)
@section('content')
    <div class="card">
        <h1>Budget &amp; cost control</h1>
        <p class="muted">{{ $tenant->name }} · period budgets with live GL variance · ETB</p>
        @if (session('status'))<p class="pill">{{ session('status') }}</p>@endif
        @foreach ($errors->all() as $error)<p class="pill" style="background:#fde8e8;color:#9b1c1c">{{ $error }}</p>@endforeach
    </div>

    <div class="card">
        <h2>Budgets</h2>
        <table>
            <tr><th>Name</th><th>Period</th><th>Status</th><th>Budgeted</th><th></th></tr>
            @forelse ($budgets as $b)
                <tr>
                    <td>{{ $b->name }}</td>
                    <td class="muted">{{ $b->period?->label ?? '—' }}</td>
                    <td><x-status :value="$b->status"/></td>
                    <td>{{ number_format($b->totalBudgetedMinor() / 100, 2) }}</td>
                    <td><a href="{{ route('budgets.show', $b) }}">Open</a></td>
                </tr>
            @empty
                <tr><td colspan="5" class="muted">No budgets yet.</td></tr>
            @endforelse
        </table>

        @if ($canManage)
            <form class="inline" method="POST" action="{{ route('budgets.store') }}" style="margin-top:12px">@csrf
                <input name="name" placeholder="Budget name" required>
                <select name="accounting_period_id" required>
                    <option value="">Period…</option>
                    @foreach ($periods as $p)<option value="{{ $p->id }}">{{ $p->label }}</option>@endforeach
                </select>
                <input name="notes" placeholder="Notes (optional)">
                <button type="submit">Create budget</button>
            </form>
            @if ($periods->isEmpty())<p class="muted" style="margin-top:8px">No accounting periods yet — create one in Finance first.</p>@endif
        @endif
    </div>
@endsection
