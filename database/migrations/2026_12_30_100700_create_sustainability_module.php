<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sustainability module (brief §8 registry code `sustainability`). Benchmarks
 * the utility-metering/ESG tracking in HMS sustainability suites: periodic
 * electricity/water/gas/waste readings per location for consumption reporting.
 * Tenant-owned (NFR-01); values stored as integers in the stated unit.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sustainability_readings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('utility', 20)->default('electricity'); // electricity|water|gas|waste|other
            $table->string('location')->nullable();
            $table->unsignedBigInteger('value_units')->default(0);
            $table->string('unit', 20)->default('kwh'); // kwh|m3|kg|l
            $table->date('period_start');
            $table->date('period_end');
            $table->string('recorded_by')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'id'], 'sustainability_tenant_id_unique');
            $table->index(['tenant_id', 'utility'], 'sustainability_utility_idx');
            $table->index(['tenant_id', 'period_end'], 'sustainability_period_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sustainability_readings');
    }
};
