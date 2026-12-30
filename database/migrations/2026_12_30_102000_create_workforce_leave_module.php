<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Workforce Management module (brief §8 registry code `workforce_management`).
 * Extends the existing HR staff directory / shift scheduler with the pieces it
 * lacks: time-off (leave) requests with an approval lifecycle. Benchmarks the
 * leave-management side of workforce suites. Tenant-owned (NFR-01); links to the
 * existing employees table via a composite FK.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leave_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('employee_id');
            $table->string('type', 20)->default('vacation'); // vacation|sick|unpaid|other
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('status', 20)->default('pending'); // pending|approved|rejected|cancelled
            $table->string('reason')->nullable();
            $table->string('decided_by')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'id'], 'leave_request_tenant_id_unique');
            $table->index(['tenant_id', 'employee_id', 'status'], 'leave_request_emp_idx');

            $table->foreign(['tenant_id', 'employee_id'])
                ->references(['tenant_id', 'id'])
                ->on('employees')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('leave_requests');
    }
};
