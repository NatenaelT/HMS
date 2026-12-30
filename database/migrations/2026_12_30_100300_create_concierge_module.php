<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Concierge & guest-request module (brief §8 registry code `concierge`).
 * Benchmarks the guest-service-request/task flow in leading HMS products
 * (OPERA concierge, HotSOS/Knowcross): a guest request is logged, prioritised,
 * assigned and tracked to completion with a response-time record. Tenant-owned
 * with composite tenant-aware FK (NFR-01).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('concierge_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('reference', 40);
            $table->unsignedBigInteger('assigned_to')->nullable(); // employee
            $table->string('category', 40)->default('general'); // transport|dining|housekeeping|wake_up|amenity|information|general
            $table->string('guest_name')->nullable();
            $table->string('location')->nullable(); // room / unit
            $table->string('title');
            $table->text('details')->nullable();
            $table->string('priority', 20)->default('normal'); // low|normal|high|urgent
            $table->string('status', 20)->default('open'); // open|in_progress|completed|cancelled
            $table->string('logged_by')->nullable();
            $table->timestamp('due_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'id'], 'concierge_tenant_id_unique');
            $table->unique(['tenant_id', 'reference'], 'concierge_reference_unique');
            $table->index(['tenant_id', 'status', 'priority'], 'concierge_status_idx');

            $table->foreign(['tenant_id', 'assigned_to'])
                ->references(['tenant_id', 'id'])
                ->on('employees')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('concierge_requests');
    }
};
