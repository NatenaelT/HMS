<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Transportation & Fleet module (brief §8 registry code `transportation_fleet`).
 * Benchmarks guest-transport tooling in resort suites: a fleet register and
 * trip bookings (airport transfers, shuttles) assigned to a vehicle, with a
 * passenger-capacity guard and a scheduled→dispatched→completed lifecycle.
 * Tenant-owned (NFR-01).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fleet_vehicles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('name');
            $table->string('plate')->nullable();
            $table->string('type', 30)->default('sedan'); // sedan|van|shuttle|suv|bus
            $table->unsignedInteger('capacity')->default(4);
            $table->string('status', 20)->default('available'); // available|maintenance|retired
            $table->timestamps();

            $table->unique(['tenant_id', 'id'], 'fleet_vehicle_tenant_id_unique');
            $table->index(['tenant_id', 'status'], 'fleet_vehicle_status_idx');
        });

        Schema::create('transport_trips', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('fleet_vehicle_id');
            $table->string('guest_name');
            $table->string('pickup');
            $table->string('dropoff');
            $table->dateTime('scheduled_for');
            $table->unsignedInteger('passengers')->default(1);
            $table->string('status', 20)->default('scheduled'); // scheduled|dispatched|completed|cancelled
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'id'], 'transport_trip_tenant_id_unique');
            $table->index(['tenant_id', 'scheduled_for'], 'transport_trip_slot_idx');

            $table->foreign(['tenant_id', 'fleet_vehicle_id'])
                ->references(['tenant_id', 'id'])
                ->on('fleet_vehicles')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('transport_trips');
        Schema::dropIfExists('fleet_vehicles');
    }
};
