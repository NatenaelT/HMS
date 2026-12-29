<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 2 — Restaurant POS order-to-cash (POS, KDS). All tenant-owned with
 * composite tenant-aware FKs. Money is integer minor units; price/tax snapshots
 * are stored on order lines and receipts (POS-02/06, §6.5).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('menu_categories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('outlet_id')->nullable();
            $table->string('name');
            $table->unsignedInteger('sort')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['tenant_id', 'id']);
            $table->foreign(['tenant_id', 'outlet_id'])->references(['tenant_id', 'id'])->on('outlets')->cascadeOnDelete();
        });

        Schema::create('menu_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('menu_category_id');
            $table->string('name');
            $table->string('sku')->nullable();
            $table->unsignedBigInteger('base_price_minor');
            $table->string('tax_class')->default('standard');
            $table->boolean('is_available')->default(true);
            $table->timestamps();
            $table->unique(['tenant_id', 'id']);
            $table->foreign(['tenant_id', 'menu_category_id'])->references(['tenant_id', 'id'])->on('menu_categories')->cascadeOnDelete();
        });

        Schema::create('menu_item_variants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('menu_item_id');
            $table->string('name');
            $table->bigInteger('price_delta_minor')->default(0);
            $table->timestamps();
            $table->unique(['tenant_id', 'id']);
            $table->foreign(['tenant_id', 'menu_item_id'])->references(['tenant_id', 'id'])->on('menu_items')->cascadeOnDelete();
        });

        Schema::create('modifiers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('name');
            $table->bigInteger('price_delta_minor')->default(0);
            $table->timestamps();
            $table->unique(['tenant_id', 'id']);
        });

        Schema::create('dining_tables', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('outlet_id');
            $table->string('name');
            $table->string('section')->nullable();
            $table->unsignedInteger('seats')->default(2);
            $table->string('status')->default('available'); // available|seated
            $table->timestamps();
            $table->unique(['tenant_id', 'id']);
            $table->foreign(['tenant_id', 'outlet_id'])->references(['tenant_id', 'id'])->on('outlets')->cascadeOnDelete();
        });

        Schema::create('shifts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('outlet_id');
            $table->unsignedBigInteger('cashier_id')->nullable();
            $table->unsignedBigInteger('opening_float_minor')->default(0);
            $table->unsignedBigInteger('expected_cash_minor')->default(0);
            $table->unsignedBigInteger('counted_cash_minor')->nullable();
            $table->bigInteger('variance_minor')->nullable();
            $table->string('status')->default('open'); // open|closed
            $table->timestamp('opened_at')->useCurrent();
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'id']);
            $table->index(['tenant_id', 'status']);
        });

        Schema::create('cash_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('shift_id');
            $table->string('type'); // in|out
            $table->unsignedBigInteger('amount_minor');
            $table->string('reason')->nullable();
            $table->timestamps();
            $table->foreign(['tenant_id', 'shift_id'])->references(['tenant_id', 'id'])->on('shifts')->cascadeOnDelete();
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('outlet_id');
            $table->unsignedBigInteger('dining_table_id')->nullable();
            $table->unsignedBigInteger('shift_id')->nullable();
            $table->string('number');
            $table->string('type')->default('dine_in'); // dine_in|takeaway|delivery|counter
            $table->string('status')->default('open');   // open|sent|in_prep|ready|served|billed|paid|closed|void
            $table->unsignedInteger('covers')->default(1);
            $table->unsignedBigInteger('subtotal_minor')->default(0);
            $table->unsignedBigInteger('discount_minor')->default(0);
            $table->unsignedBigInteger('tax_minor')->default(0);
            $table->unsignedBigInteger('total_minor')->default(0);
            $table->unsignedBigInteger('paid_minor')->default(0);
            $table->unsignedBigInteger('opened_by')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'number']);
            $table->index(['tenant_id', 'status']);
            $table->foreign(['tenant_id', 'outlet_id'])->references(['tenant_id', 'id'])->on('outlets')->cascadeOnDelete();
            $table->foreign(['tenant_id', 'shift_id'])->references(['tenant_id', 'id'])->on('shifts')->cascadeOnDelete();
        });

        Schema::create('order_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('menu_item_id')->nullable();
            $table->unsignedBigInteger('menu_item_variant_id')->nullable();
            $table->string('name');                 // snapshot
            $table->unsignedInteger('quantity')->default(1);
            $table->unsignedBigInteger('unit_price_minor'); // snapshot incl. variant
            $table->unsignedBigInteger('line_total_minor');
            $table->string('tax_class')->default('standard');
            $table->string('notes')->nullable();
            $table->unsignedInteger('course')->default(1);
            $table->string('status')->default('draft'); // draft|sent|void
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'id']);
            $table->foreign(['tenant_id', 'order_id'])->references(['tenant_id', 'id'])->on('orders')->cascadeOnDelete();
        });

        Schema::create('order_line_modifiers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('order_line_id');
            $table->unsignedBigInteger('modifier_id')->nullable();
            $table->string('name');                   // snapshot
            $table->bigInteger('price_delta_minor')->default(0);
            $table->timestamps();
            $table->foreign(['tenant_id', 'order_line_id'])->references(['tenant_id', 'id'])->on('order_lines')->cascadeOnDelete();
        });

        Schema::create('kitchen_tickets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('station_id')->nullable();
            $table->string('status')->default('new'); // new|accepted|preparing|ready|served
            $table->timestamp('routed_at')->useCurrent();
            $table->timestamp('ready_at')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'id']);
            $table->foreign(['tenant_id', 'order_id'])->references(['tenant_id', 'id'])->on('orders')->cascadeOnDelete();
        });

        Schema::create('kitchen_ticket_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('kitchen_ticket_id');
            $table->unsignedBigInteger('order_line_id');
            $table->timestamps();
            $table->foreign(['tenant_id', 'kitchen_ticket_id'])->references(['tenant_id', 'id'])->on('kitchen_tickets')->cascadeOnDelete();
        });

        Schema::create('order_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('order_id');
            $table->string('type');
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->json('data')->nullable();
            $table->timestamp('occurred_at')->useCurrent();
            $table->foreign(['tenant_id', 'order_id'])->references(['tenant_id', 'id'])->on('orders')->cascadeOnDelete();
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('shift_id')->nullable();
            $table->string('method'); // cash|card_ref|mobile|bank|room_charge|credit
            $table->unsignedBigInteger('amount_minor');
            $table->string('reference')->nullable();
            $table->string('idempotency_key');
            $table->string('status')->default('captured'); // captured|void
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            // Duplicate tender callbacks never double-charge (POS-07, AT-06).
            $table->unique(['tenant_id', 'idempotency_key'], 'payment_idempotent');
            $table->foreign(['tenant_id', 'order_id'])->references(['tenant_id', 'id'])->on('orders')->cascadeOnDelete();
        });

        Schema::create('refunds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('order_id');
            $table->unsignedBigInteger('payment_id')->nullable();
            $table->unsignedBigInteger('amount_minor');
            $table->string('reason');
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestamps();
            $table->foreign(['tenant_id', 'order_id'])->references(['tenant_id', 'id'])->on('orders')->cascadeOnDelete();
        });

        Schema::create('receipts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('order_id');
            $table->string('number');
            $table->json('payload'); // immutable snapshot for reprint (POS-09)
            $table->unsignedBigInteger('copy_of')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'number']);
            $table->foreign(['tenant_id', 'order_id'])->references(['tenant_id', 'id'])->on('orders')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        foreach ([
            'receipts', 'refunds', 'payments', 'order_events', 'kitchen_ticket_lines',
            'kitchen_tickets', 'order_line_modifiers', 'order_lines', 'orders',
            'cash_movements', 'shifts', 'dining_tables', 'modifiers',
            'menu_item_variants', 'menu_items', 'menu_categories',
        ] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
