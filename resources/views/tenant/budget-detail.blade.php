@extends('layouts.app')
@section('title', $budget->name.' — '.$tenant->name)
@section('content')
    <div class="card">
        <h1>{{ $budget->name }}</h1>
        <p class="muted">{{ $tenant->name }} · period {{ $budget->period?->label ?? '—' }} · status {{ $budget->status }}</p>
        @if (session('status'))<p class="pill">{{ session('status') }}</p>@endif
        @foreach ($errors->all() as $error)<p class="pill" style="background:#fde8e8;color:#9b1c1c">{{ $error }}</p>@endforeach
        <p class="muted" style="margin-top:8px">
            Budgeted <strong>{{ number_format($totals['budgeted_minor'] / 100, 2) }}</strong>
            · Actual <strong>{{ number_format($totals['actual_minor'] / 100, 2) }}</strong>
            · Variance <strong>{{ number_format($totals['variance_minor'] / 100, 2) }}</strong>
        </p>
        <p><a href="{{ route('budgets.index') }}">← All budgets</a></p>
    </div>

    <div class="card">
        <h2>Variance by account</h2>
        <table>
            <tr><th>Account</th><th>Budgeted</th><th>Actual (GL)</th><th>Variance</th><th>Used %</th></tr>
            @forelse ($rows as $r)
                <tr>
                    <td>{{ $r['account']->code }} · {{ $r['account']->name }}</td>
                    <td>{{ number_format($r['budgeted_minor'] / 100, 2) }}</td>
                    <td>{{ number_format($r['actual_minor'] / 100, 2) }}</td>
                    <td>{{ number_format($r['variance_minor'] / 100, 2) }}</td>
                    <td class="muted">{{ $r['utilisation_pct'] }}%</td>
                </tr>
            @empty
                <tr><td colspan="5" class="muted">No budget lines yet.</td></tr>
            @endforelse
        </table>

        @if ($canManage && $budget->status !== 'closed')
            <form class="inline" method="POST" action="{{ route('budgets.lines.store', $budget) }}" style="margin-top:12px">@csrf
                <select name="ledger_account_id" required>
                    <option value="">Account…</option>
                    @foreach ($accounts as $a)<option value="{{ $a->id }}">{{ $a->code }} · {{ $a->name }}</option>@endforeach
                </select>
                <input name="budgeted" type="number" step="0.01" min="0" placeholder="Budgeted" style="width:120px" required>
                <button type="submit">Set line</button>
            </form>
        @endif
    </div>

    @if ($canManage)
        <div class="card">
            <h2>Status</h2>
            <form class="inline" method="POST" action="{{ route('budgets.status', $budget) }}">@csrf @method('PATCH')
                <select name="status">@foreach ($statuses as $s)<option value="{{ $s }}" @selected($s === $budget->status)>{{ $s }}</option>@endforeach</select>
                <button type="submit">Update</button>
            </form>
        </div>
    @endif
@endsection
