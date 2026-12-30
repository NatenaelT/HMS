<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Spa & Wellness module (brief §8 registry code `spa_wellness`). Benchmarks the
 * spa booking tooling in hospitality suites: a catalogue of treatments (with
 * duration and price) and timed appointments with a booked→completed lifecycle.
 * The appointment snapshots the treatment price. Tenant-owned (NFR-01); money
 * in integer minor units.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('spa_services', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('name');
            $table->unsignedInteger('duration_minutes')->default(60);
            $table->bigInteger('price_minor')->default(0);
            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->unique(['tenant_id', 'id'], 'spa_service_tenant_id_unique');
        });

        Schema::create('spa_appointments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('spa_service_id');
            $table->string('guest_name');
            $table->string('therapist')->nullable();
            $table->dateTime('scheduled_for');
            $table->bigInteger('price_minor')->default(0); // snapshot of service price
            $table->string('status', 20)->default('booked'); // booked|completed|cancelled|no_show
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'id'], 'spa_appointment_tenant_id_unique');
            $table->index(['tenant_id', 'scheduled_for'], 'spa_appointment_slot_idx');

            $table->foreign(['tenant_id', 'spa_service_id'])
                ->references(['tenant_id', 'id'])
                ->on('spa_services')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('spa_appointments');
        Schema::dropIfExists('spa_services');
    }
};
