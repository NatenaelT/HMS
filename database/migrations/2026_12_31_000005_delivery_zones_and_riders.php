<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 3 — delivery zones, server-side fees and rider management (spec §33/§36).
 *
 * Adds configurable delivery zones (flat fee, minimum order, free-delivery
 * threshold, ETA) and a first-class rider entity (replacing the free-text driver
 * name), then links both onto delivery orders with a server-computed fee. All
 * tenant-owned with composite tenant-aware FKs; fees are never client-supplied.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('delivery_zones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('outlet_id')->nullable();
            $table->string('name');
            $table->bigInteger('flat_fee_minor')->default(0);
            $table->bigInteger('min_order_minor')->default(0);
            $table->bigInteger('free_threshold_minor')->nullable();
            $table->unsignedInteger('eta_minutes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->foreign(['tenant_id', 'outlet_id'])
                ->references(['tenant_id', 'id'])->on('outlets')->cascadeOnDelete();
        });

        Schema::create('delivery_riders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('outlet_id')->nullable();
            $table->string('name');
            $table->string('phone')->nullable();
            $table->string('vehicle_type')->nullable();
            $table->string('vehicle_reg')->nullable();
            $table->string('status')->default('active'); // active|inactive|suspended
            $table->boolean('is_available')->default(true);
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->foreign(['tenant_id', 'outlet_id'])
                ->references(['tenant_id', 'id'])->on('outlets')->cascadeOnDelete();
        });

        Schema::table('delivery_orders', function (Blueprint $table) {
            $table->unsignedBigInteger('delivery_zone_id')->nullable()->after('address');
            $table->unsignedBigInteger('delivery_rider_id')->nullable()->after('driver_name');
            $table->bigInteger('subtotal_minor')->default(0)->after('total_minor');
            $table->bigInteger('delivery_fee_minor')->default(0)->after('subtotal_minor');

            $table->foreign(['tenant_id', 'delivery_zone_id'])
                ->references(['tenant_id', 'id'])->on('delivery_zones')->restrictOnDelete();
            $table->foreign(['tenant_id', 'delivery_rider_id'])
                ->references(['tenant_id', 'id'])->on('delivery_riders')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('delivery_orders', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'delivery_zone_id']);
            $table->dropForeign(['tenant_id', 'delivery_rider_id']);
            $table->dropColumn(['delivery_zone_id', 'delivery_rider_id', 'subtotal_minor', 'delivery_fee_minor']);
        });

        Schema::dropIfExists('delivery_riders');
        Schema::dropIfExists('delivery_zones');
    }
};
