<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Quality & Compliance module (brief §8 registry code `quality_compliance`).
 * Benchmarks the audit/inspection workflow in HMS quality suites: an audit is
 * scheduled, conducted and scored pass/fail with findings. Tenant-owned
 * (NFR-01); score is an integer 0–100.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('compliance_audits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('reference', 40);
            $table->string('title');
            $table->string('type', 30)->default('internal'); // internal|external|regulatory
            $table->string('status', 20)->default('scheduled'); // scheduled|in_progress|passed|failed
            $table->unsignedTinyInteger('score')->nullable(); // 0-100
            $table->string('auditor')->nullable();
            $table->date('scheduled_for')->nullable();
            $table->text('findings')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'id'], 'audit_tenant_id_unique');
            $table->unique(['tenant_id', 'reference'], 'audit_reference_unique');
            $table->index(['tenant_id', 'status'], 'audit_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('compliance_audits');
    }
};
