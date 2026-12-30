<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Room Service module (brief §8 registry code `room_service`). Benchmarks
 * in-room dining in hotel suites: an order placed for a room, with line items
 * whose prices are snapshotted server-side, a received→preparing→delivered
 * lifecycle, and an optional charge-to-folio flag. Tenant-owned (NFR-01);
 * totals are recomputed from line items, never client-supplied.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('room_service_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('reference', 20);
            $table->string('room_number', 40);
            $table->string('guest_name')->nullable();
            $table->string('status', 20)->default('received'); // received|preparing|delivered|cancelled
            $table->boolean('charge_to_folio')->default(true);
            $table->bigInteger('total_minor')->default(0);
            $table->text('notes')->nullable();
            $table->timestamp('received_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'id'], 'room_service_order_tenant_id_unique');
            $table->unique(['tenant_id', 'reference'], 'room_service_order_reference_unique');
            $table->index(['tenant_id', 'status'], 'room_service_order_status_idx');
        });

        Schema::create('room_service_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('room_service_order_id');
            // Snapshot reference only (price is copied onto the line); resolved
            // through the tenant scope in the service, so no composite FK (which
            // would force cascade/null semantics that lose order history).
            $table->unsignedBigInteger('menu_item_id')->nullable();
            $table->string('description');
            $table->unsignedInteger('quantity')->default(1);
            $table->bigInteger('unit_price_minor')->default(0);
            $table->bigInteger('line_total_minor')->default(0);
            $table->timestamps();

            $table->unique(['tenant_id', 'id'], 'room_service_item_tenant_id_unique');

            $table->foreign(['tenant_id', 'room_service_order_id'])
                ->references(['tenant_id', 'id'])
                ->on('room_service_orders')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('room_service_items');
        Schema::dropIfExists('room_service_orders');
    }
};
