<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bar Management module (brief §8 registry code `bar_management`). Benchmarks
 * the bar-tab workflow in POS suites: an open tab accrues beverage lines with
 * snapshotted prices and a server-computed running total, then is settled or
 * voided. Tenant-owned (NFR-01); totals are never client-supplied.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bar_tabs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('reference', 20);
            $table->string('name'); // guest/tab label
            $table->unsignedBigInteger('dining_table_id')->nullable(); // soft link, resolved in service
            $table->string('status', 20)->default('open'); // open|settled|void
            $table->bigInteger('total_minor')->default(0);
            $table->text('notes')->nullable();
            $table->timestamp('opened_at')->nullable();
            $table->timestamp('settled_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'id'], 'bar_tab_tenant_id_unique');
            $table->unique(['tenant_id', 'reference'], 'bar_tab_reference_unique');
            $table->index(['tenant_id', 'status'], 'bar_tab_status_idx');
        });

        Schema::create('bar_tab_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('bar_tab_id');
            $table->unsignedBigInteger('menu_item_id')->nullable(); // snapshot reference only
            $table->string('description');
            $table->unsignedInteger('quantity')->default(1);
            $table->bigInteger('unit_price_minor')->default(0);
            $table->bigInteger('line_total_minor')->default(0);
            $table->timestamps();

            $table->unique(['tenant_id', 'id'], 'bar_tab_item_tenant_id_unique');

            $table->foreign(['tenant_id', 'bar_tab_id'])
                ->references(['tenant_id', 'id'])
                ->on('bar_tabs')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bar_tab_items');
        Schema::dropIfExists('bar_tabs');
    }
};
