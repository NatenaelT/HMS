<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 2 slice 4 — no-code discounts & promotional codes (spec §24).
 *
 * Platform-global commercial offers (not tenant-owned). All validation and the
 * discount amount are computed on the server; the browser only ever submits a
 * code. Supports fixed / percentage, windows, usage caps, minimum purchase, a
 * maximum discount and optional package eligibility.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('discounts', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('name');
            $table->string('type', 16)->default('percentage'); // percentage|fixed
            $table->unsignedInteger('value')->default(0);        // percent (0-100) or minor units
            $table->unsignedBigInteger('min_purchase_minor')->default(0);
            $table->unsignedBigInteger('max_discount_minor')->nullable();
            $table->json('plan_ids')->nullable();                // null => all packages
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->unsignedInteger('max_uses')->nullable();     // null => unlimited
            $table->unsignedInteger('used_count')->default(0);
            $table->boolean('requires_approval')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['is_active', 'code']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('discounts');
    }
};
