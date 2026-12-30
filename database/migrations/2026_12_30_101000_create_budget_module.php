<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Budget & Cost Control module (brief §8 registry code `budget_cost_control`).
 * Benchmarks the departmental budgeting / P&L-variance tooling in OPERA, Mews
 * and Cloudbeds: a budget is scoped to an accounting period and holds one line
 * per ledger account with a budgeted amount; actuals are read live from posted
 * GL journal lines, so variance is always reconciled to the books. Tenant-owned
 * (NFR-01); money is integer minor units.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('budgets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('accounting_period_id');
            $table->string('name');
            $table->string('status', 20)->default('draft'); // draft|active|closed
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'id'], 'budget_tenant_id_unique');
            $table->index(['tenant_id', 'status'], 'budget_status_idx');

            $table->foreign(['tenant_id', 'accounting_period_id'])
                ->references(['tenant_id', 'id'])
                ->on('accounting_periods')
                ->cascadeOnDelete();
        });

        Schema::create('budget_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('budget_id');
            $table->unsignedBigInteger('ledger_account_id');
            $table->bigInteger('budgeted_minor')->default(0);
            $table->timestamps();

            $table->unique(['tenant_id', 'id'], 'budget_line_tenant_id_unique');
            // One budget line per account within a budget.
            $table->unique(['tenant_id', 'budget_id', 'ledger_account_id'], 'budget_line_unique');

            $table->foreign(['tenant_id', 'budget_id'])
                ->references(['tenant_id', 'id'])
                ->on('budgets')
                ->cascadeOnDelete();
            $table->foreign(['tenant_id', 'ledger_account_id'])
                ->references(['tenant_id', 'id'])
                ->on('ledger_accounts')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('budget_lines');
        Schema::dropIfExists('budgets');
    }
};
