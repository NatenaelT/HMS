<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Accounts Receivable module (brief §8 registry code `accounts_receivable`).
 * Complements the existing Accounts Payable / general ledger: customer invoices
 * and receipts that post to the AR control account (1100). Tenant-owned
 * (NFR-01); money is integer minor units.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('receivable_invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('reference', 40);
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->string('customer_name'); // snapshot (invoices are immutable records)
            $table->date('issue_date');
            $table->date('due_date')->nullable();
            $table->unsignedBigInteger('amount_minor');
            $table->unsignedBigInteger('paid_minor')->default(0);
            $table->string('status', 20)->default('open'); // open|part_paid|paid|void
            $table->text('description')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'id'], 'ar_invoice_tenant_id_unique');
            $table->unique(['tenant_id', 'reference'], 'ar_invoice_reference_unique');
            $table->index(['tenant_id', 'status'], 'ar_invoice_status_idx');

            $table->foreign(['tenant_id', 'customer_id'])
                ->references(['tenant_id', 'id'])
                ->on('customers')
                ->cascadeOnDelete();
        });

        Schema::create('receivable_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('receivable_invoice_id');
            $table->unsignedBigInteger('amount_minor');
            $table->string('method', 20)->default('cash'); // cash|bank|mobile|card_ref
            $table->string('reference')->nullable();
            $table->date('received_on');
            $table->timestamps();

            $table->unique(['tenant_id', 'id'], 'ar_payment_tenant_id_unique');
            $table->index(['tenant_id', 'receivable_invoice_id'], 'ar_payment_invoice_idx');

            $table->foreign(['tenant_id', 'receivable_invoice_id'])
                ->references(['tenant_id', 'id'])
                ->on('receivable_invoices')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('receivable_payments');
        Schema::dropIfExists('receivable_invoices');
    }
};
