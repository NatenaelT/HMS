<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Table Reservation module (brief §8 registry code `table_reservation`).
 * Benchmarks the reservation book in restaurant suites: a timed booking against
 * an existing dining table, with party size, guest details and a
 * booked→seated→completed lifecycle. Overlapping bookings on the same table are
 * rejected in the service. Tenant-owned (NFR-01).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('table_reservations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('dining_table_id');
            $table->string('guest_name');
            $table->string('guest_phone')->nullable();
            $table->unsignedInteger('party_size');
            $table->dateTime('reserved_for');
            $table->unsignedInteger('duration_minutes')->default(90);
            $table->string('status', 20)->default('booked'); // booked|seated|completed|cancelled|no_show
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'id'], 'table_reservation_tenant_id_unique');
            $table->index(['tenant_id', 'dining_table_id', 'reserved_for'], 'table_reservation_slot_idx');

            $table->foreign(['tenant_id', 'dining_table_id'])
                ->references(['tenant_id', 'id'])
                ->on('dining_tables')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('table_reservations');
    }
};
