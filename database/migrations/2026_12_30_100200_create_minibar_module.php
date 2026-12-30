<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Minibar module (brief §8 registry code `minibar`). Benchmarks the minibar
 * catalogue + consumption-posting flow in leading HMS products: a priced item
 * catalogue, and consumption records (per room/location) that can be charged to
 * a folio. Both tables are tenant-owned with composite tenant-aware FKs
 * (NFR-01); prices are integer minor units.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('minibar_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('name');
            $table->string('sku', 60)->nullable();
            $table->string('category', 40)->default('beverage'); // beverage|snack|spirit|other
            $table->unsignedBigInteger('price_minor')->default(0);
            $table->unsignedInteger('par_level')->default(0);
            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->unique(['tenant_id', 'id'], 'minibar_item_tenant_id_unique');
            $table->unique(['tenant_id', 'sku'], 'minibar_item_sku_unique');
            $table->index(['tenant_id', 'active'], 'minibar_item_active_idx');
        });

        Schema::create('minibar_consumptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('minibar_item_id');
            $table->string('location'); // room / unit
            $table->unsignedInteger('quantity')->default(1);
            $table->unsignedBigInteger('unit_price_minor')->default(0); // snapshot at time of posting
            $table->unsignedBigInteger('total_minor')->default(0);
            $table->string('status', 20)->default('pending'); // pending|charged|voided
            $table->boolean('charge_to_folio')->default(true);
            $table->string('posted_by')->nullable();
            $table->timestamp('consumed_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'id'], 'minibar_consumption_tenant_id_unique');
            $table->index(['tenant_id', 'status'], 'minibar_consumption_status_idx');

            $table->foreign(['tenant_id', 'minibar_item_id'])
                ->references(['tenant_id', 'id'])
                ->on('minibar_items')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('minibar_consumptions');
        Schema::dropIfExists('minibar_items');
    }
};
