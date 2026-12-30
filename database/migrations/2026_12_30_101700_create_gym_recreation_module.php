<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Gym & Recreation module (brief §8 registry code `gym_recreation`). Benchmarks
 * recreation/class scheduling in resort suites: scheduled classes with a seat
 * capacity and member bookings that cannot exceed capacity. Tenant-owned
 * (NFR-01).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gym_classes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('name');
            $table->string('instructor')->nullable();
            $table->dateTime('scheduled_for');
            $table->unsignedInteger('duration_minutes')->default(60);
            $table->unsignedInteger('capacity')->default(10);
            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->unique(['tenant_id', 'id'], 'gym_class_tenant_id_unique');
            $table->index(['tenant_id', 'scheduled_for'], 'gym_class_slot_idx');
        });

        Schema::create('gym_bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('gym_class_id');
            $table->string('member_name');
            $table->string('status', 20)->default('booked'); // booked|attended|cancelled
            $table->timestamps();

            $table->unique(['tenant_id', 'id'], 'gym_booking_tenant_id_unique');
            $table->index(['tenant_id', 'gym_class_id'], 'gym_booking_class_idx');

            $table->foreign(['tenant_id', 'gym_class_id'])
                ->references(['tenant_id', 'id'])
                ->on('gym_classes')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gym_bookings');
        Schema::dropIfExists('gym_classes');
    }
};
