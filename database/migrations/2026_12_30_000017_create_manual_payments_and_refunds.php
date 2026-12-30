<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 2 slice 7 — manual payments, refunds and credit notes (spec §25, §26).
 *
 * All tenant-owned. Entry and approval are separate actors (manual payments);
 * refunds are never "completed" before provider confirmation or an authorised
 * documented settlement; historical records are preserved (no hard delete).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('manual_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('billing_invoice_id')->constrained('billing_invoices')->cascadeOnDelete();
            $table->unsignedBigInteger('amount_minor');
            $table->string('currency', 3)->default('ETB');
            $table->string('method', 32)->default('bank_transfer');
            $table->string('reference')->unique();        // bank/transfer reference (no duplicates)
            $table->text('evidence_note')->nullable();
            $table->date('paid_on')->nullable();
            $table->string('status', 16)->default('recorded'); // recorded|approved|rejected
            $table->unsignedBigInteger('recorded_by');
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'status']);
        });

        Schema::create('subscription_refunds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('billing_invoice_id')->constrained('billing_invoices')->cascadeOnDelete();
            $table->unsignedBigInteger('amount_minor');
            $table->string('currency', 3)->default('ETB');
            $table->string('reason')->nullable();
            $table->string('status', 16)->default('requested'); // requested|approved|completed|rejected
            $table->unsignedBigInteger('requested_by');
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->string('provider_reference')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'status']);
        });

        Schema::create('subscription_credit_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('billing_invoice_id')->nullable()->constrained('billing_invoices')->nullOnDelete();
            $table->foreignId('refund_id')->nullable()->constrained('subscription_refunds')->nullOnDelete();
            $table->string('credit_no')->unique();
            $table->unsignedBigInteger('amount_minor');
            $table->string('currency', 3)->default('ETB');
            $table->string('reason')->nullable();
            $table->string('status', 16)->default('issued'); // issued|applied|void
            $table->unsignedBigInteger('issued_by');
            $table->timestamps();

            $table->index(['tenant_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_credit_notes');
        Schema::dropIfExists('subscription_refunds');
        Schema::dropIfExists('manual_payments');
    }
};
