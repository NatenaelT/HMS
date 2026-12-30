<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 2 slice 4 — subscription payment receipts (spec §23).
 *
 * A receipt is issued only for a verified (or authorised manual) payment, exactly
 * once per paid invoice. Tenant-owned. The unique (tenant_id, billing_invoice_id)
 * constraint makes duplicate issuance impossible even under concurrent callbacks.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscription_receipts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('billing_invoice_id')->constrained('billing_invoices')->cascadeOnDelete();
            $table->foreignId('payment_attempt_id')->nullable()->constrained('payment_attempts')->nullOnDelete();
            $table->string('receipt_no')->unique();
            $table->unsignedBigInteger('amount_minor');
            $table->string('currency', 3)->default('ETB');
            $table->string('method', 32)->default('chapa'); // chapa|manual_bank_transfer|...
            $table->string('provider_reference')->nullable(); // tx_ref / provider id
            $table->json('snapshot');
            $table->timestamp('issued_at')->useCurrent();
            $table->timestamps();

            $table->unique(['tenant_id', 'billing_invoice_id'], 'receipt_once_per_invoice');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_receipts');
    }
};
