<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Food Delivery & Tracking module (brief §8 registry code `food_delivery`).
 * Benchmarks delivery/dispatch in restaurant suites: an order placed for a
 * delivery address, with snapshotted line prices, a server-computed total, a
 * driver assignment and a received→preparing→out_for_delivery→delivered
 * tracking lifecycle. Tenant-owned (NFR-01); totals never client-supplied.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('delivery_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('reference', 20);
            $table->string('customer_name');
            $table->string('phone')->nullable();
            $table->string('address');
            $table->string('driver_name')->nullable();
            $table->string('status', 24)->default('received'); // received|preparing|out_for_delivery|delivered|cancelled
            $table->bigInteger('total_minor')->default(0);
            $table->text('notes')->nullable();
            $table->timestamp('placed_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'id'], 'delivery_order_tenant_id_unique');
            $table->unique(['tenant_id', 'reference'], 'delivery_order_reference_unique');
            $table->index(['tenant_id', 'status'], 'delivery_order_status_idx');
        });

        Schema::create('delivery_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('delivery_order_id');
            $table->unsignedBigInteger('menu_item_id')->nullable(); // snapshot reference only
            $table->string('description');
            $table->unsignedInteger('quantity')->default(1);
            $table->bigInteger('unit_price_minor')->default(0);
            $table->bigInteger('line_total_minor')->default(0);
            $table->timestamps();

            $table->unique(['tenant_id', 'id'], 'delivery_order_item_tenant_id_unique');

            $table->foreign(['tenant_id', 'delivery_order_id'])
                ->references(['tenant_id', 'id'])
                ->on('delivery_orders')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('delivery_order_items');
        Schema::dropIfExists('delivery_orders');
    }
};
