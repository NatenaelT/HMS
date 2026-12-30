<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tenant add-on subscriptions (spec §21). A tenant purchases a catalogue add-on
 * at a quantity; entitlement (extra capacity or an unlocked module feature) is
 * granted ONLY once the linked invoice is paid. Price/frequency/entitlement keys
 * are snapshotted at purchase so later catalogue edits never re-price or
 * re-scope an existing add-on. Tenant-owned and fail-closed scoped.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_addons', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('addon_id')->constrained('addons');
            $table->foreignId('subscription_id')->nullable()->constrained('subscriptions')->nullOnDelete();
            $table->foreignId('billing_invoice_id')->nullable()->constrained('billing_invoices')->nullOnDelete();
            // pending_payment|active|canceled|expired
            $table->string('state')->default('pending_payment');
            $table->unsignedInteger('quantity')->default(1);
            // Snapshots taken at purchase time (integer minor units; no floats).
            $table->unsignedBigInteger('unit_price_minor');
            $table->string('currency', 3)->default('ETB');
            $table->string('billing_frequency');               // monthly|quarterly|annual|one_time
            $table->string('feature_key')->nullable();         // module add-ons: unlocked entitlement flag
            $table->string('capacity_meter_key')->nullable();  // capacity add-ons: metered key topped up
            $table->timestamp('activated_at')->nullable();
            $table->timestamp('current_period_end')->nullable();
            $table->timestamp('canceled_at')->nullable();
            $table->string('cancel_reason')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'state']);
            // One pending/active row per (tenant, invoice) keeps activation idempotent.
            $table->unique(['tenant_id', 'billing_invoice_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_addons');
    }
};
