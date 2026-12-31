<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 3 — Restaurant floor & table management depth (spec §4).
 *
 * Adds a configurable floor/area model (dining halls, terraces, VIP rooms,
 * private dining, bar seating, outdoor seating, food courts) and enriches the
 * existing minimal `dining_tables` with the attributes the spec requires: a
 * stable table code, the full occupancy-status lifecycle, QR ordering token,
 * assigned waiter, reservable flag and active flag. All tenant-owned with
 * composite tenant-aware FKs; nothing here weakens the fail-closed scope.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dining_areas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('outlet_id');
            $table->string('name');
            // dining_hall|terrace|vip|private|bar|outdoor|food_court
            $table->string('type')->default('dining_hall');
            $table->unsignedInteger('display_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->index(['tenant_id', 'outlet_id']);
            $table->foreign(['tenant_id', 'outlet_id'])
                ->references(['tenant_id', 'id'])->on('outlets')->cascadeOnDelete();
        });

        Schema::table('dining_tables', function (Blueprint $table) {
            $table->unsignedBigInteger('dining_area_id')->nullable()->after('outlet_id');
            $table->string('code')->nullable()->after('name');
            $table->unsignedBigInteger('assigned_waiter_id')->nullable()->after('seats');
            $table->string('qr_token', 64)->nullable()->after('status');
            $table->boolean('reservable')->default(true)->after('qr_token');
            $table->boolean('is_active')->default(true)->after('reservable');

            $table->unique(['tenant_id', 'qr_token']);
            $table->index(['tenant_id', 'dining_area_id']);
            // A composite FK with ON DELETE SET NULL is impossible here because
            // tenant_id is NOT NULL; RESTRICT keeps the tenant-aware FK and forces
            // tables to be reassigned before an area can be removed.
            $table->foreign(['tenant_id', 'dining_area_id'])
                ->references(['tenant_id', 'id'])->on('dining_areas')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('dining_tables', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'dining_area_id']);
            $table->dropUnique(['tenant_id', 'qr_token']);
            $table->dropIndex(['tenant_id', 'dining_area_id']);
            $table->dropColumn(['dining_area_id', 'code', 'assigned_waiter_id', 'qr_token', 'reservable', 'is_active']);
        });

        Schema::dropIfExists('dining_areas');
    }
};
