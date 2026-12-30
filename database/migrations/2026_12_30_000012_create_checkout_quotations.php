<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 2 slice 3 — permanent subscription quotation snapshot (spec §6, §9).
 *
 * Before a customer is redirected to payment, the server stores an immutable
 * quotation: the chosen package version, billing cycle, selected add-ons and the
 * server-computed totals. Prices are NEVER taken from the browser — the snapshot
 * is the single source of truth the invoice and payment are reconciled against.
 *
 * Tenant-owned (fail-closed scope + tenant_id). Pre-tenant (pending registration)
 * quotations are a later slice; this covers the authenticated upgrade/renew path.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('checkout_quotations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('plan_version_id')->constrained('plan_versions');
            $table->string('reference')->unique();            // QUO-...
            $table->string('billing_cycle', 16)->default('monthly'); // monthly|quarterly|annual
            $table->string('currency', 3)->default('ETB');
            $table->unsignedBigInteger('package_amount_minor')->default(0);
            $table->unsignedBigInteger('addons_amount_minor')->default(0);
            $table->unsignedBigInteger('setup_fee_minor')->default(0);
            $table->unsignedBigInteger('discount_minor')->default(0);
            $table->unsignedBigInteger('tax_minor')->default(0);
            $table->unsignedBigInteger('total_minor')->default(0);
            // Full immutable breakdown: line items, add-on selections, capacities.
            $table->json('snapshot');
            $table->string('status', 16)->default('quoted'); // quoted|converted|expired
            $table->unsignedBigInteger('created_by')->nullable();
            $table->foreignId('billing_invoice_id')->nullable()->constrained('billing_invoices')->nullOnDelete();
            $table->timestamps();

            $table->index(['tenant_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('checkout_quotations');
    }
};
