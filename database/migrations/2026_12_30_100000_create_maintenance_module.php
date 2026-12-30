<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Engineering & Maintenance module (brief §8 registry code `engineering_maintenance`).
 * Benchmarks the asset register + work-order workflow that leading HMS products
 * (Oracle OPERA, Mews, Cloudbeds) ship: a tenant keeps a register of maintainable
 * assets with preventive-service schedules, and raises, assigns and tracks work
 * orders through a controlled lifecycle.
 *
 * Both tables are tenant-owned children with a composite tenant-aware foreign key,
 * so a work order can never reference an asset or employee in another tenant
 * (same rule as the tenancy kernel, NFR-01). Costs are integer minor units.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('maintenance_assets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('name');
            $table->string('code', 60)->nullable();
            $table->string('category', 40)->default('equipment'); // equipment|electrical|plumbing|hvac|structural|it|safety|vehicle|general
            $table->string('location')->nullable();
            $table->string('status', 30)->default('operational'); // operational|needs_attention|out_of_service|retired
            $table->unsignedInteger('service_interval_days')->nullable(); // null = no preventive schedule
            $table->date('last_serviced_on')->nullable();
            $table->date('next_service_on')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'id'], 'maint_asset_tenant_id_unique');
            $table->unique(['tenant_id', 'code'], 'maint_asset_code_unique');
            $table->index(['tenant_id', 'status'], 'maint_asset_status_idx');
            $table->index(['tenant_id', 'next_service_on'], 'maint_asset_due_idx');
        });

        Schema::create('maintenance_work_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('reference', 40); // human reference, unique per tenant
            $table->unsignedBigInteger('asset_id')->nullable();
            $table->unsignedBigInteger('assigned_to')->nullable(); // employee
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('category', 40)->default('general');
            $table->string('priority', 20)->default('medium'); // low|medium|high|urgent
            $table->string('status', 20)->default('open'); // open|assigned|in_progress|on_hold|resolved|closed|cancelled
            $table->string('location')->nullable();
            $table->string('source_key')->nullable(); // idempotency key (preventive generation)
            $table->unsignedBigInteger('cost_minor')->nullable();
            $table->string('reported_by')->nullable();
            $table->text('resolution')->nullable();
            $table->timestamp('due_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'reference'], 'maint_wo_reference_unique');
            $table->unique(['tenant_id', 'source_key'], 'maint_wo_source_unique');
            $table->index(['tenant_id', 'status', 'priority'], 'maint_wo_status_idx');

            // Composite tenant-aware FKs (NFR-01): an optional asset/assignee can
            // only ever reference a row in the same tenant. Cascade matches the
            // kernel convention and keeps tenant teardown clean; the console never
            // hard-deletes assets or employees (both are retired via status).
            $table->foreign(['tenant_id', 'asset_id'])
                ->references(['tenant_id', 'id'])
                ->on('maintenance_assets')
                ->cascadeOnDelete();

            $table->foreign(['tenant_id', 'assigned_to'])
                ->references(['tenant_id', 'id'])
                ->on('employees')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('maintenance_work_orders');
        Schema::dropIfExists('maintenance_assets');
    }
};
