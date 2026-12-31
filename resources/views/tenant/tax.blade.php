@extends('layouts.app')
@section('title', 'Tax & fiscal — '.$tenant->name)
@section('content')
    <div class="card">
        <h1>Tax &amp; fiscal</h1>
        <p class="muted">{{ $tenant->name }} · rate table &amp; period returns · reconciles to GL tax payable · ETB</p>
        @if (session('status'))<p class="pill">{{ session('status') }}</p>@endif
        @foreach ($errors->all() as $error)<p class="pill" style="background:#fde8e8;color:#9b1c1c">{{ $error }}</p>@endforeach
    </div>

    <div class="card">
        <h2>Rates</h2>
        <table>
            <tr><th>Code</th><th>Name</th><th>Kind</th><th>Rate</th><th>Active</th></tr>
            @forelse ($rates as $r)
                <tr>
                    <td>{{ $r->code }}</td>
                    <td>{{ $r->name }}</td>
                    <td class="muted">{{ $r->kind }}</td>
                    <td>{{ number_format($r->rate_bps / 100, 2) }}%</td>
                    <td class="muted">{{ $r->active ? 'yes' : 'no' }}</td>
                </tr>
            @empty
                <tr><td colspan="5" class="muted">No rates yet.</td></tr>
            @endforelse
        </table>
        @if ($canManage)
            <form class="inline" method="POST" action="{{ route('tax.rates.store') }}" style="margin-top:12px">@csrf
                <input name="code" placeholder="Code (e.g. VAT15)" required>
                <input name="name" placeholder="Name" required>
                <select name="kind">@foreach ($kinds as $k)<option value="{{ $k }}">{{ $k }}</option>@endforeach</select>
                <input name="rate_pct" type="number" step="0.01" min="0" placeholder="Rate %" style="width:90px" required>
                <button type="submit">Save rate</button>
            </form>
        @endif
    </div>

    <div class="card">
        <h2>Returns</h2>
        <table>
            <tr><th>Period</th><th>Kind</th><th>Taxable base</th><th>Tax due</th><th>GL payable</th><th>Status</th>@if ($canManage)<th></th>@endif</tr>
            @forelse ($filings as $f)
                <tr>
                    <td>{{ $f->period?->label ?? '—' }}</td>
                    <td class="muted">{{ $f->kind }}</td>
                    <td>{{ number_format($f->taxable_base_minor / 100, 2) }}</td>
                    <td>{{ number_format($f->tax_due_minor / 100, 2) }}</td>
                    <td class="muted">{{ number_format(($payableByPeriod[$f->accounting_period_id] ?? 0) / 100, 2) }}</td>
                    <td><x-status :value="$f->status"/></td>
                    @if ($canManage)
                        <td>
                            @if ($f->status === 'draft')
                                <form class="inline" method="POST" action="{{ route('tax.filings.advance', $f) }}">@csrf<input type="hidden" name="action" value="file"><button type="submit">Mark filed</button></form>
                            @elseif ($f->status === 'filed')
                                <form class="inline" method="POST" action="{{ route('tax.filings.advance', $f) }}">@csrf<input type="hidden" name="action" value="pay"><button type="submit">Mark paid</button></form>
                            @else
                                <span class="muted">—</span>
                            @endif
                        </td>
                    @endif
                </tr>
            @empty
                <tr><td colspan="{{ $canManage ? 7 : 6 }}" class="muted">No returns yet.</td></tr>
            @endforelse
        </table>
        @if ($canManage)
            <form class="inline" method="POST" action="{{ route('tax.filings.store') }}" style="margin-top:12px">@csrf
                <select name="accounting_period_id" required>
                    <option value="">Period…</option>
                    @foreach ($periods as $p)<option value="{{ $p->id }}">{{ $p->label }} (GL {{ number_format(($payableByPeriod[$p->id] ?? 0) / 100, 2) }})</option>@endforeach
                </select>
                <select name="kind">@foreach ($kinds as $k)<option value="{{ $k }}">{{ $k }}</option>@endforeach</select>
                <input name="taxable_base" type="number" step="0.01" min="0" placeholder="Taxable base" style="width:120px" required>
                <input name="tax_due" type="number" step="0.01" min="0" placeholder="Tax due" style="width:110px" required>
                <input name="reference" placeholder="Ref (optional)" style="width:110px">
                <button type="submit">Create return</button>
            </form>
            @if ($periods->isEmpty())<p class="muted" style="margin-top:8px">No accounting periods yet — create one in Finance first.</p>@endif
        @endif
    </div>
@endsection
