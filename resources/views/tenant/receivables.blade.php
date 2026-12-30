@extends('layouts.app')
@section('title', 'Accounts receivable — '.$tenant->name)
@section('content')
    <div class="card">
        <h1>Accounts receivable</h1>
        <p class="muted">{{ $tenant->name }} · customer invoices and receipts · posts to the ledger · ETB</p>
        @if (session('status'))<p class="pill">{{ session('status') }}</p>@endif
        @foreach ($errors->all() as $error)<p class="pill" style="background:#fde8e8;color:#9b1c1c">{{ $error }}</p>@endforeach
        <p class="muted" style="margin-top:8px">Outstanding: <strong>{{ number_format($outstanding / 100, 2) }}</strong></p>
    </div>

    @if ($canManage)
        <div class="card">
            <h2>Issue an invoice</h2>
            <form class="inline" method="POST" action="{{ route('receivables.store') }}">@csrf
                <select name="customer_id" onchange="if(this.value){document.getElementById('ar_cn').value=this.options[this.selectedIndex].text}">
                    <option value="">— customer —</option>
                    @foreach ($customers as $c)<option value="{{ $c->id }}">{{ $c->name }}</option>@endforeach
                </select>
                <input id="ar_cn" name="customer_name" placeholder="Bill to" required>
                <input name="amount" type="number" step="0.01" min="0.01" placeholder="Amount" required style="width:120px">
                <input name="issue_date" type="date" required>
                <input name="due_date" type="date">
                <input name="description" placeholder="Description">
                <button type="submit">Issue</button>
            </form>
        </div>
    @endif

    <div class="card">
        <h2>Invoices</h2>
        <table>
            <tr><th>Ref</th><th>Customer</th><th>Issued</th><th>Due</th><th>Amount</th><th>Paid</th><th>Outstanding</th><th>Status</th>@if ($canManage)<th>Action</th>@endif</tr>
            @forelse ($invoices as $inv)
                <tr>
                    <td>{{ $inv->reference }}</td>
                    <td>{{ $inv->customer_name }}</td>
                    <td class="muted">{{ $inv->issue_date?->toDateString() }}</td>
                    <td class="muted">{{ $inv->due_date?->toDateString() ?? '—' }}</td>
                    <td>{{ number_format($inv->amount_minor / 100, 2) }}</td>
                    <td>{{ number_format($inv->paid_minor / 100, 2) }}</td>
                    <td>{{ number_format($inv->outstandingMinor() / 100, 2) }}</td>
                    <td>{{ str_replace('_',' ',$inv->status) }}</td>
                    @if ($canManage)
                        <td>
                            @if (in_array($inv->status, ['open','part_paid']))
                                <form class="inline" method="POST" action="{{ route('receivables.pay', $inv) }}">@csrf
                                    <input name="amount" type="number" step="0.01" min="0.01" placeholder="Amount" style="width:100px" required>
                                    <select name="method">@foreach ($methods as $m)<option value="{{ $m }}">{{ $m }}</option>@endforeach</select>
                                    <input name="received_on" type="date" value="{{ now()->toDateString() }}" required>
                                    <button type="submit">Receipt</button>
                                </form>
                                @if ($inv->paid_minor === 0)
                                    <form class="inline" method="POST" action="{{ route('receivables.void', $inv) }}">@csrf<button type="submit">Void</button></form>
                                @endif
                            @else<span class="muted">—</span>@endif
                        </td>
                    @endif
                </tr>
            @empty
                <tr><td colspan="{{ $canManage ? 9 : 8 }}" class="muted">No invoices.</td></tr>
            @endforelse
        </table>
    </div>
@endsection
