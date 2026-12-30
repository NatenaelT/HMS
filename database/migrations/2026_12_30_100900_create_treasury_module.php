<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cash & Treasury module (brief §8 registry code `cash_treasury`). Benchmarks
 * the cash-book / bank-book with transfers and reconciliation in HMS treasury
 * suites: a register of cash/bank/mobile accounts and their movements, with a
 * computed running balance. Tenant-owned (NFR-01); money is integer minor units.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('treasury_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('name');
            $table->string('type', 20)->default('cash'); // cash|bank|mobile
            $table->string('reference')->nullable(); // bank account no. / till
            $table->string('currency', 3)->default('ETB');
            $table->bigInteger('opening_balance_minor')->default(0);
            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->unique(['tenant_id', 'id'], 'treasury_account_tenant_id_unique');
            $table->index(['tenant_id', 'active'], 'treasury_account_active_idx');
        });

        Schema::create('treasury_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('treasury_account_id');
            $table->string('direction', 4); // in|out
            $table->unsignedBigInteger('amount_minor');
            $table->string('category', 40)->default('general'); // deposit|withdrawal|transfer|fee|general
            $table->string('reference')->nullable();
            $table->string('transfer_group')->nullable(); // links the two legs of a transfer
            $table->boolean('reconciled')->default(false);
            $table->date('occurred_on');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'id'], 'treasury_txn_tenant_id_unique');
            $table->index(['tenant_id', 'treasury_account_id'], 'treasury_txn_account_idx');

            $table->foreign(['tenant_id', 'treasury_account_id'])
                ->references(['tenant_id', 'id'])
                ->on('treasury_accounts')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('treasury_transactions');
        Schema::dropIfExists('treasury_accounts');
    }
};
