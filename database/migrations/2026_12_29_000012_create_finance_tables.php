<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 5 — Finance subledger + payables (FIN, PRC-05). Money posts as balanced
 * debit/credit journal entries into a configurable chart of accounts (FIN-01/04);
 * posted entries are immutable and idempotent on source_key. Reporting periods
 * can be locked to reject backdated postings (FIN-06). Supplier invoices support
 * PO match with a duplicate-invoice block (PRC-05). All tenant-owned.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ledger_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('code');
            $table->string('name');
            $table->string('type'); // asset|liability|revenue|expense|tax
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'code']);
        });

        Schema::create('accounting_periods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('label');           // e.g. 2027-01
            $table->date('start_date');
            $table->date('end_date');          // inclusive
            $table->string('status')->default('open'); // open|locked
            $table->string('reason')->nullable();
            $table->timestamp('locked_at')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'label']);
        });

        Schema::create('journal_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('source_type');     // pos_order|folio|supplier_invoice|payment|adjustment
            $table->unsignedBigInteger('source_id')->nullable();
            $table->string('description');
            $table->date('business_date');
            $table->timestamp('posted_at')->useCurrent();
            $table->timestamps();
            $table->unique(['tenant_id', 'id']);
            // Same transaction can't post twice (FIN-04).
            $table->string('source_key');
            $table->unique(['tenant_id', 'source_key'], 'journal_entry_idempotent');
            $table->index(['tenant_id', 'business_date']);
        });

        Schema::create('journal_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('journal_entry_id');
            $table->unsignedBigInteger('ledger_account_id');
            $table->unsignedBigInteger('debit_minor')->default(0);
            $table->unsignedBigInteger('credit_minor')->default(0);
            $table->timestamps();
            $table->foreign(['tenant_id', 'journal_entry_id'])->references(['tenant_id', 'id'])->on('journal_entries')->cascadeOnDelete();
            $table->foreign(['tenant_id', 'ledger_account_id'])->references(['tenant_id', 'id'])->on('ledger_accounts')->cascadeOnDelete();
        });

        Schema::create('supplier_invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('supplier_id');
            $table->unsignedBigInteger('purchase_order_id')->nullable();
            $table->string('number');
            $table->date('invoice_date');
            $table->date('due_date')->nullable();
            $table->unsignedBigInteger('subtotal_minor');
            $table->unsignedBigInteger('tax_minor')->default(0);
            $table->unsignedBigInteger('total_minor');
            $table->unsignedBigInteger('paid_minor')->default(0);
            $table->string('status')->default('open'); // open|matched|disputed|paid
            $table->string('match_notes')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'id']);
            // Duplicate supplier invoice blocked (PRC-05).
            $table->unique(['tenant_id', 'supplier_id', 'number'], 'supplier_invoice_unique');
            $table->foreign(['tenant_id', 'supplier_id'])->references(['tenant_id', 'id'])->on('suppliers')->cascadeOnDelete();
            $table->foreign(['tenant_id', 'purchase_order_id'])->references(['tenant_id', 'id'])->on('purchase_orders')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        foreach (['supplier_invoices', 'journal_lines', 'journal_entries', 'accounting_periods', 'ledger_accounts'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
