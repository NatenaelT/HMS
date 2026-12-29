@extends('layouts.app')
@section('title', 'HR & payroll — '.$tenant->name)
@section('content')
    <div class="card">
        <h1>Staff &amp; payroll</h1>
        <p class="muted">{{ $tenant->name }} · directory, scheduling and monthly payroll · amounts in ETB</p>
        @if (session('status'))<p class="pill">{{ session('status') }}</p>@endif
        @foreach ($errors->all() as $error)<p class="pill" style="background:#fde8e8;color:#9b1c1c">{{ $error }}</p>@endforeach
    </div>

    <div class="card">
        <h2>Employees</h2>
        <table>
            <tr><th>Name</th><th>Role</th><th>Basis</th><th>Rate</th><th>Schedule shift</th></tr>
            @forelse ($employees as $employee)
                <tr>
                    <td>{{ $employee->name }}</td>
                    <td class="muted">{{ $employee->job_title ?? '—' }}</td>
                    <td>{{ $employee->pay_basis }}</td>
                    <td>{{ number_format($employee->base_rate_minor / 100, 2) }}{{ $employee->pay_basis === 'hourly' ? '/hr' : '/mo' }}</td>
                    <td>
                        <form class="inline" method="POST" action="{{ route('hr.shifts.schedule', $employee) }}">@csrf
                            <input name="starts_at" type="datetime-local" required>
                            <input name="ends_at" type="datetime-local" required>
                            <button type="submit">Add</button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="5" class="muted">No employees yet.</td></tr>
            @endforelse
        </table>
        <form class="inline" method="POST" action="{{ route('hr.employees.store') }}" style="margin-top:12px">@csrf
            <input name="name" placeholder="Full name" required>
            <input name="job_title" placeholder="Job title">
            <select name="employment_type"><option value="full_time">full-time</option><option value="part_time">part-time</option><option value="casual">casual</option></select>
            <select name="pay_basis"><option value="monthly">monthly</option><option value="hourly">hourly</option></select>
            <input name="base_rate_minor" type="number" placeholder="Rate (minor)" min="0" required>
            <button type="submit">Add employee</button>
        </form>
    </div>

    <div class="card">
        <h2>Payroll</h2>
        <p class="muted">Applies the Ethiopian PAYE schedule and pension (7% employee, 11% employer). Posts to the subledger as wages expense + liabilities when finance is enabled.</p>
        <form class="inline" method="POST" action="{{ route('hr.payroll.run') }}">@csrf
            <input name="period_start" type="date" required>
            <input name="period_end" type="date" required>
            <button type="submit">Run payroll</button>
        </form>
        <table style="margin-top:12px">
            <tr><th>Period</th><th>Slips</th><th>Gross</th><th>Tax</th><th>Pension (ee)</th><th>Net</th></tr>
            @forelse ($payRuns as $run)
                <tr>
                    <td>{{ $run->period_label }}</td>
                    <td>{{ $run->slips->count() }}</td>
                    <td>{{ number_format($run->slips->sum('gross_minor') / 100, 2) }}</td>
                    <td>{{ number_format($run->slips->sum('income_tax_minor') / 100, 2) }}</td>
                    <td>{{ number_format($run->slips->sum('pension_employee_minor') / 100, 2) }}</td>
                    <td>{{ number_format($run->slips->sum('net_minor') / 100, 2) }}</td>
                </tr>
            @empty
                <tr><td colspan="6" class="muted">No payroll runs yet.</td></tr>
            @endforelse
        </table>
    </div>
@endsection
