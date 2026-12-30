<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Food Safety module (brief §8 registry code `food_safety`). Benchmarks digital
 * HACCP logging: recurring temperature/hygiene/cleaning checks per area with a
 * pass/fail result and optional corrective action. Tenant-owned (NFR-01);
 * temperatures stored as integer tenths of a degree (no floats).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('food_safety_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('area'); // kitchen / walk-in fridge / freezer / storage
            $table->string('check_type', 30)->default('temperature'); // temperature|cleaning|hygiene|delivery|general
            $table->integer('reading_tenths')->nullable(); // e.g. 41 => 4.1°C
            $table->boolean('passed')->default(true);
            $table->string('threshold_note')->nullable();
            $table->text('corrective_action')->nullable();
            $table->string('checked_by')->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('checked_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'id'], 'food_check_tenant_id_unique');
            $table->index(['tenant_id', 'passed'], 'food_check_passed_idx');
            $table->index(['tenant_id', 'check_type'], 'food_check_type_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('food_safety_checks');
    }
};
