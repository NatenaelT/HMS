<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tax & Fiscal Management module (brief §8 registry code `tax_fiscal`).
 * Benchmarks the fiscal/tax tooling in hospitality ERPs for the Ethiopian
 * regime: a configurable rate table (VAT, TOT, withholding, excise) and
 * period-based tax returns with a draft→filed→paid lifecycle, reconcilable
 * against the GL tax-payable account. Tenant-owned (NFR-01); rates in basis
 * points, money in integer minor units.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tax_rates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('code', 40);
            $table->string('name');
            $table->string('kind', 20)->default('vat'); // vat|tot|withholding|excise
            $table->unsignedInteger('rate_bps'); // basis points: 1500 = 15%
            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->unique(['tenant_id', 'id'], 'tax_rate_tenant_id_unique');
            $table->unique(['tenant_id', 'code'], 'tax_rate_code_unique');
        });

        Schema::create('tax_filings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('accounting_period_id');
            $table->string('kind', 20); // vat|tot|withholding|excise
            $table->bigInteger('taxable_base_minor')->default(0);
            $table->bigInteger('tax_due_minor')->default(0);
            $table->string('status', 20)->default('draft'); // draft|filed|paid
            $table->string('reference')->nullable();
            $table->date('filed_on')->nullable();
            $table->date('paid_on')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'id'], 'tax_filing_tenant_id_unique');
            $table->index(['tenant_id', 'status'], 'tax_filing_status_idx');

            $table->foreign(['tenant_id', 'accounting_period_id'])
                ->references(['tenant_id', 'id'])
                ->on('accounting_periods')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tax_filings');
        Schema::dropIfExists('tax_rates');
    }
};
