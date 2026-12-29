<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 4 — Inventory + light procurement (INV, PRC subset). Stock is a signed
 * movement ledger with computed balances (INV-02/03), never a mutable quantity.
 * Quantities are stored as integers in each item's BASE unit (e.g. grams, ml,
 * each); cost is integer minor units. Recipes deplete ingredients on POS sale,
 * closing the AT-05 stock loop. POs receive goods (partial, never over),
 * transfers move stock, counts post approved variance once (AT-07).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('outlet_id')->nullable(); // null = shared across tenant
            $table->string('name');
            $table->string('sku')->nullable();
            $table->string('category')->nullable();
            $table->string('base_unit');                         // g | ml | each
            $table->string('purchase_unit')->nullable();         // kg | l | case
            $table->unsignedInteger('purchase_to_base_factor')->default(1); // 1 kg = 1000 g
            $table->unsignedBigInteger('last_cost_minor')->default(0);       // per base unit
            $table->string('cost_method')->default('average');   // average | last
            $table->unsignedBigInteger('min_qty_base')->default(0);
            $table->unsignedBigInteger('max_qty_base')->nullable();
            $table->boolean('allow_negative')->default(false);   // INV-06 per-item policy
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['tenant_id', 'id']);
            $table->foreign(['tenant_id', 'outlet_id'])->references(['tenant_id', 'id'])->on('outlets')->cascadeOnDelete();
        });

        Schema::create('stock_locations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('outlet_id')->nullable();
            $table->string('name');
            $table->string('type')->default('store'); // store | kitchen | outlet
            $table->boolean('is_default')->default(false);
            $table->timestamps();
            $table->unique(['tenant_id', 'id']);
            $table->foreign(['tenant_id', 'outlet_id'])->references(['tenant_id', 'id'])->on('outlets')->cascadeOnDelete();
        });

        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('inventory_item_id');
            $table->unsignedBigInteger('stock_location_id');
            $table->string('type'); // goods_receipt|consumption|transfer_in|transfer_out|count_adjustment|waste|opening|return
            $table->bigInteger('quantity_base');     // signed: in > 0, out < 0
            $table->unsignedBigInteger('unit_cost_minor')->nullable();
            $table->string('reference')->nullable();
            $table->string('source_key');            // idempotency (recipe depletion, GRN line, count)
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->timestamp('occurred_at')->useCurrent();
            $table->timestamps();
            // A replayed source posts one movement (INV-02 signed + actor; AT-05/07).
            $table->unique(['tenant_id', 'source_key'], 'stock_movement_idempotent');
            $table->index(['tenant_id', 'inventory_item_id', 'stock_location_id'], 'stock_movement_balance_idx');
            $table->foreign(['tenant_id', 'inventory_item_id'])->references(['tenant_id', 'id'])->on('inventory_items')->cascadeOnDelete();
            $table->foreign(['tenant_id', 'stock_location_id'])->references(['tenant_id', 'id'])->on('stock_locations')->cascadeOnDelete();
        });

        Schema::create('recipes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('menu_item_id');
            $table->unsignedInteger('yield_qty')->default(1);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'menu_item_id']);
            $table->foreign(['tenant_id', 'menu_item_id'])->references(['tenant_id', 'id'])->on('menu_items')->cascadeOnDelete();
        });

        Schema::create('recipe_components', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('recipe_id');
            $table->unsignedBigInteger('inventory_item_id');
            $table->unsignedBigInteger('quantity_base'); // base units consumed per yield
            $table->timestamps();
            $table->foreign(['tenant_id', 'recipe_id'])->references(['tenant_id', 'id'])->on('recipes')->cascadeOnDelete();
            $table->foreign(['tenant_id', 'inventory_item_id'])->references(['tenant_id', 'id'])->on('inventory_items')->cascadeOnDelete();
        });

        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('name');
            $table->string('contact')->nullable();
            $table->string('terms')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['tenant_id', 'id']);
        });

        Schema::create('purchase_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('supplier_id');
            $table->unsignedBigInteger('stock_location_id'); // receive-to
            $table->string('number');
            $table->string('status')->default('draft'); // draft|approved|partially_received|received|cancelled
            $table->string('currency', 3)->default('ETB');
            $table->string('notes')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'number']);
            $table->foreign(['tenant_id', 'supplier_id'])->references(['tenant_id', 'id'])->on('suppliers')->cascadeOnDelete();
            $table->foreign(['tenant_id', 'stock_location_id'])->references(['tenant_id', 'id'])->on('stock_locations')->cascadeOnDelete();
        });

        Schema::create('purchase_order_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('purchase_order_id');
            $table->unsignedBigInteger('inventory_item_id');
            $table->unsignedBigInteger('ordered_qty_base');
            $table->unsignedBigInteger('received_qty_base')->default(0);
            $table->unsignedBigInteger('unit_cost_minor')->default(0); // per base unit
            $table->timestamps();
            $table->unique(['tenant_id', 'id']);
            $table->foreign(['tenant_id', 'purchase_order_id'])->references(['tenant_id', 'id'])->on('purchase_orders')->cascadeOnDelete();
            $table->foreign(['tenant_id', 'inventory_item_id'])->references(['tenant_id', 'id'])->on('inventory_items')->cascadeOnDelete();
        });

        Schema::create('stock_counts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('stock_location_id');
            $table->string('status')->default('open'); // open|approved|cancelled
            $table->date('effective_date');
            $table->boolean('blind')->default(true);
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'id']);
            $table->foreign(['tenant_id', 'stock_location_id'])->references(['tenant_id', 'id'])->on('stock_locations')->cascadeOnDelete();
        });

        Schema::create('stock_count_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('stock_count_id');
            $table->unsignedBigInteger('inventory_item_id');
            $table->bigInteger('counted_qty_base');
            $table->bigInteger('system_qty_base')->nullable();   // snapshot at approval
            $table->bigInteger('variance_qty_base')->nullable();
            $table->timestamps();
            $table->foreign(['tenant_id', 'stock_count_id'])->references(['tenant_id', 'id'])->on('stock_counts')->cascadeOnDelete();
            $table->foreign(['tenant_id', 'inventory_item_id'])->references(['tenant_id', 'id'])->on('inventory_items')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        foreach ([
            'stock_count_lines', 'stock_counts', 'purchase_order_lines', 'purchase_orders',
            'suppliers', 'recipe_components', 'recipes', 'stock_movements',
            'stock_locations', 'inventory_items',
        ] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
