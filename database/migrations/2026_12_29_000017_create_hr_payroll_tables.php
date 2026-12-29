<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 10 — HR & payroll (CRM-05/06). A staff directory, published work shifts,
 * and payroll runs that compute gross pay, Ethiopian PAYE income tax, pension
 * (employee + employer) and net pay per employee. A pay run is idempotent per
 * period and, with the finance entitlement, posts wages expense and the matching
 * tax / pension / net-payable liabilities to the subledger.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('job_title')->nullable();
            $table->string('employment_type')->default('full_time'); // full_time|part_time|casual
            $table->string('pay_basis')->default('monthly');         // monthly|hourly
            $table->unsignedBigInteger('base_rate_minor')->default(0); // monthly salary or hourly rate
            $table->string('status')->default('active');             // active|inactive
            $table->date('hired_on')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'id'], 'employee_tenant_id_unique');
            $table->index(['tenant_id', 'status'], 'employee_status_idx');
        });

        Schema::create('work_shifts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('employee_id');
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->string('status')->default('scheduled'); // scheduled|published|worked|cancelled
            $table->timestamps();
            $table->index(['tenant_id', 'employee_id', 'starts_at', 'ends_at'], 'shift_window_idx');
            $table->foreign(['tenant_id', 'employee_id'])->references(['tenant_id', 'id'])->on('employees')->cascadeOnDelete();
        });

        Schema::create('pay_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('period_label');
            $table->date('period_start');
            $table->date('period_end');
            $table->string('status')->default('draft'); // draft|approved
            $table->string('source_key');
            $table->timestamps();
            $table->unique(['tenant_id', 'id'], 'pay_run_tenant_id_unique');
            $table->unique(['tenant_id', 'source_key'], 'pay_run_idempotent');
        });

        Schema::create('pay_slips', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('pay_run_id');
            $table->unsignedBigInteger('employee_id');
            $table->unsignedBigInteger('gross_minor')->default(0);
            $table->unsignedBigInteger('income_tax_minor')->default(0);
            $table->unsignedBigInteger('pension_employee_minor')->default(0);
            $table->unsignedBigInteger('pension_employer_minor')->default(0);
            $table->unsignedBigInteger('other_deductions_minor')->default(0);
            $table->unsignedBigInteger('net_minor')->default(0);
            $table->timestamps();
            $table->unique(['tenant_id', 'pay_run_id', 'employee_id'], 'pay_slip_unique');
            $table->foreign(['tenant_id', 'pay_run_id'])->references(['tenant_id', 'id'])->on('pay_runs')->cascadeOnDelete();
            $table->foreign(['tenant_id', 'employee_id'])->references(['tenant_id', 'id'])->on('employees')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pay_slips');
        Schema::dropIfExists('pay_runs');
        Schema::dropIfExists('work_shifts');
        Schema::dropIfExists('employees');
    }
};
