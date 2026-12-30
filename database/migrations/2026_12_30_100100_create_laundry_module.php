<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Laundry & valet module (brief §8 registry code `laundry`). Benchmarks the
 * guest-laundry + in-house linen flow in leading HMS products: an order carries
 * line items (garments/linen with a service type), moves through a controlled
 * lifecycle, and can be charged to a folio. Both tables are tenant-owned with a
 * composite tenant-aware foreign key (NFR-01); money is integer minor units.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('laundry_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('reference', 40);
            $table->string('type', 20)->default('guest'); // guest|house
            $table->string('customer_name')->nullable();
            $table->string('location')->nullable(); // room / department
            $table->string('status', 20)->default('received'); // received|processing|ready|delivered|cancelled
            $table->boolean('express')->default(false);
            $table->boolean('charge_to_folio')->default(false);
            $table->unsignedBigInteger('total_minor')->default(0);
            $table->text('notes')->nullable();
            $table->timestamp('received_at')->nullable();
            $table->timestamp('promised_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'id'], 'laundry_order_tenant_id_unique');
            $table->unique(['tenant_id', 'reference'], 'laundry_order_reference_unique');
            $table->index(['tenant_id', 'status'], 'laundry_order_status_idx');
        });

        Schema::create('laundry_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('laundry_order_id');
            $table->string('description');
            $table->string('service', 20)->default('wash'); // wash|dry_clean|press|iron
            $table->unsignedInteger('quantity')->default(1);
            $table->unsignedBigInteger('unit_price_minor')->default(0);
            $table->unsignedBigInteger('line_total_minor')->default(0);
            $table->timestamps();

            $table->unique(['tenant_id', 'id'], 'laundry_item_tenant_id_unique');
            $table->index(['tenant_id', 'laundry_order_id'], 'laundry_item_order_idx');

            $table->foreign(['tenant_id', 'laundry_order_id'])
                ->references(['tenant_id', 'id'])
                ->on('laundry_orders')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('laundry_order_items');
        Schema::dropIfExists('laundry_orders');
    }
};
