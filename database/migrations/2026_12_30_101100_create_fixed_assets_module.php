<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fixed Asset Management module (brief §8 registry code `fixed_assets`).
 * Benchmarks the property asset register in hospitality ERPs: a register of
 * capital assets with straight-line depreciation (accumulated depreciation and
 * net book value derived from acquisition cost, salvage and useful life) plus
 * disposal with gain/loss. Tenant-owned (NFR-01); money is integer minor units.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fixed_assets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('name');
            $table->string('category', 40)->default('equipment'); // equipment|furniture|vehicle|building|it|other
            $table->string('asset_tag')->nullable();
            $table->date('acquired_on');
            $table->bigInteger('cost_minor');
            $table->bigInteger('salvage_minor')->default(0);
            $table->unsignedInteger('useful_life_months');
            $table->string('status', 20)->default('active'); // active|disposed
            $table->date('disposed_on')->nullable();
            $table->bigInteger('disposal_proceeds_minor')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'id'], 'fixed_asset_tenant_id_unique');
            $table->index(['tenant_id', 'status'], 'fixed_asset_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fixed_assets');
    }
};
