@extends('layouts.app')
@section('title', 'Cash & treasury — '.$tenant->name)
@section('content')
    <div class="card">
        <h1>Cash &amp; treasury</h1>
        <p class="muted">{{ $tenant->name }} · cash, bank and mobile accounts · ETB</p>
        @if (session('status'))<p class="pill">{{ session('status') }}</p>@endif
        @foreach ($errors->all() as $error)<p class="pill" style="background:#fde8e8;color:#9b1c1c">{{ $error }}</p>@endforeach
        <p class="muted" style="margin-top:8px">Total position: <strong>{{ number_format($totalMinor / 100, 2) }}</strong></p>
    </div>

    <div class="card">
        <h2>Accounts</h2>
        <table>
            <tr><th>Account</th><th>Type</th><th>Reference</th><th>Balance</th>@if ($canManage)<th>Movement</th>@endif</tr>
            @forelse ($accounts as $a)
                <tr>
                    <td>{{ $a->name }}</td>
                    <td class="muted">{{ $a->type }}</td>
                    <td class="muted">{{ $a->reference ?? '—' }}</td>
                    <td>{{ number_format($a->balanceMinor() / 100, 2) }}</td>
                    @if ($canManage)
                        <td>
                            <form class="inline" method="POST" action="{{ route('treasury.transactions.store', $a) }}">@csrf
                                <select name="direction"><option value="in">in</option><option value="out">out</option></select>
                                <input name="amount" type="number" step="0.01" min="0.01" placeholder="Amount" style="width:100px" required>
                                <select name="category">@foreach ($categories as $c)<option value="{{ $c }}">{{ $c }}</option>@endforeach</select>
                                <input name="occurred_on" type="date" value="{{ now()->toDateString() }}" required>
                                <button type="submit">Post</button>
                            </form>
                        </td>
                    @endif
                </tr>
            @empty
                <tr><td colspan="{{ $canManage ? 5 : 4 }}" class="muted">No accounts yet.</td></tr>
            @endforelse
        </table>
        @if ($canManage)
            <form class="inline" method="POST" action="{{ route('treasury.accounts.store') }}" style="margin-top:12px">@csrf
                <input name="name" placeholder="Account name" required>
                <select name="type">@foreach ($types as $t)<option value="{{ $t }}">{{ $t }}</option>@endforeach</select>
                <input name="reference" placeholder="Bank a/c / till">
                <input name="opening_balance" type="number" step="0.01" min="0" placeholder="Opening balance" style="width:140px">
                <button type="submit">Open account</button>
            </form>
            @if ($accounts->count() >= 2)
                <form class="inline" method="POST" action="{{ route('treasury.transfer') }}" style="margin-top:10px">@csrf
                    <span class="muted">Transfer</span>
                    <select name="from_id">@foreach ($accounts as $a)<option value="{{ $a->id }}">{{ $a->name }}</option>@endforeach</select>
                    →
                    <select name="to_id">@foreach ($accounts as $a)<option value="{{ $a->id }}">{{ $a->name }}</option>@endforeach</select>
                    <input name="amount" type="number" step="0.01" min="0.01" placeholder="Amount" style="width:100px" required>
                    <input name="occurred_on" type="date" value="{{ now()->toDateString() }}" required>
                    <button type="submit">Transfer</button>
                </form>
            @endif
        @endif
    </div>

    <div class="card">
        <h2>Recent movements</h2>
        <table>
            <tr><th>Date</th><th>Account</th><th>Direction</th><th>Amount</th><th>Category</th><th>Reference</th></tr>
            @forelse ($recent as $t)
                <tr>
                    <td class="muted">{{ $t->occurred_on?->toDateString() }}</td>
                    <td>{{ $t->account?->name ?? '—' }}</td>
                    <td>{{ $t->direction }}</td>
                    <td>{{ number_format($t->amount_minor / 100, 2) }}</td>
                    <td class="muted">{{ $t->category }}</td>
                    <td class="muted">{{ $t->reference ?? '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="muted">No movements.</td></tr>
            @endforelse
        </table>
    </div>
@endsection
