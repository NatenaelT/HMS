<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Platform-managed reference catalogues (brief §27): business categories,
 * property types, currencies, languages, timezones, payment-method types, tax
 * categories, document types, device categories, notification types, service
 * categories, administrative statuses, job positions and employment types.
 *
 * These are platform-global reference data (no tenant_id). Tenant-managed
 * catalogues such as departments live on the tenant side (business structure).
 * Each item carries an English + Amharic label and an active flag (§24, §27).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('master_data_items', function (Blueprint $table) {
            $table->id();
            $table->string('catalog', 60);          // e.g. business_category, currency
            $table->string('code', 60);
            $table->string('label');
            $table->string('label_am')->nullable();  // Amharic translation (§24)
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['catalog', 'code']);
            $table->index(['catalog', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('master_data_items');
    }
};
