<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Security & Incident module (brief §8 registry code `security_incident`).
 * Benchmarks the incident-log/investigation flow in HMS safety suites: an
 * incident is logged with a type and severity, investigated and resolved, with
 * an audit trail. Tenant-owned with composite tenant-aware FK (NFR-01).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('security_incidents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('reference', 40);
            $table->unsignedBigInteger('assigned_to')->nullable(); // employee
            $table->string('type', 40)->default('general'); // theft|injury|fire|security_breach|property_damage|guest_dispute|general
            $table->string('severity', 20)->default('minor'); // minor|moderate|major|critical
            $table->string('status', 20)->default('reported'); // reported|investigating|resolved|closed
            $table->string('location')->nullable();
            $table->string('title');
            $table->text('description')->nullable();
            $table->text('action_taken')->nullable();
            $table->string('reported_by')->nullable();
            $table->boolean('authorities_notified')->default(false);
            $table->timestamp('occurred_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'id'], 'incident_tenant_id_unique');
            $table->unique(['tenant_id', 'reference'], 'incident_reference_unique');
            $table->index(['tenant_id', 'status', 'severity'], 'incident_status_idx');

            $table->foreign(['tenant_id', 'assigned_to'])
                ->references(['tenant_id', 'id'])
                ->on('employees')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('security_incidents');
    }
};
