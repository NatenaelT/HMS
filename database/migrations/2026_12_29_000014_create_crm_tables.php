<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 7 — CRM: customers, loyalty, feedback and events (CRM-01..04). All
 * tenant-owned with composite tenant-aware FKs. Loyalty is a signed points
 * ledger (balance = Σ points); coupons track redemption limits and expiry;
 * events detect venue conflicts. Consent flags separate marketing from service.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->boolean('consent_marketing')->default(false);
            $table->boolean('consent_service')->default(true);
            $table->unsignedBigInteger('merged_into_id')->nullable(); // set when merged away
            $table->timestamps();
            $table->unique(['tenant_id', 'id']);
            $table->foreign(['tenant_id', 'merged_into_id'])->references(['tenant_id', 'id'])->on('customers')->cascadeOnDelete();
        });

        Schema::create('loyalty_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('customer_id');
            $table->bigInteger('points');       // signed: earn > 0, redeem/expire < 0
            $table->string('type');             // earn|redeem|adjust|expire
            $table->string('reference')->nullable();
            $table->string('source_key');       // idempotency
            $table->timestamp('occurred_at')->useCurrent();
            $table->timestamps();
            $table->unique(['tenant_id', 'source_key'], 'loyalty_txn_idempotent');
            $table->foreign(['tenant_id', 'customer_id'])->references(['tenant_id', 'id'])->on('customers')->cascadeOnDelete();
        });

        Schema::create('coupons', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('code');
            $table->string('kind');             // percent|amount
            $table->unsignedBigInteger('value'); // bps for percent, minor units for amount
            $table->unsignedInteger('max_redemptions')->nullable();
            $table->unsignedInteger('times_redeemed')->default(0);
            $table->date('starts_on')->nullable();
            $table->date('expires_on')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'code'], 'coupon_code_unique');
        });

        Schema::create('feedback', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->string('kind')->default('review'); // review|complaint
            $table->unsignedTinyInteger('rating')->nullable(); // 1..5
            $table->string('subject')->nullable();
            $table->text('body')->nullable();
            $table->string('status')->default('open'); // open|in_progress|resolved
            $table->unsignedBigInteger('owner_id')->nullable();
            $table->text('resolution')->nullable();
            $table->timestamps();
            // Composite tenant-aware FK: cascade (tenant_id is non-nullable, so SET NULL is invalid).
            $table->foreign(['tenant_id', 'customer_id'])->references(['tenant_id', 'id'])->on('customers')->cascadeOnDelete();
        });

        Schema::create('venues', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('property_id')->nullable();
            $table->string('name');
            $table->unsignedInteger('capacity')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['tenant_id', 'id']);
            $table->foreign(['tenant_id', 'property_id'])->references(['tenant_id', 'id'])->on('properties')->cascadeOnDelete();
        });

        Schema::create('event_bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('venue_id');
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->string('title');
            $table->dateTime('start_at');
            $table->dateTime('end_at');
            $table->unsignedInteger('guest_count')->default(0);
            $table->string('package')->nullable();
            $table->unsignedBigInteger('quote_minor')->default(0);
            $table->unsignedBigInteger('deposit_minor')->default(0);
            $table->string('status')->default('confirmed'); // hold|confirmed|cancelled
            $table->timestamps();
            $table->unique(['tenant_id', 'id']);
            $table->index(['tenant_id', 'venue_id', 'start_at', 'end_at'], 'event_venue_window_idx');
            $table->foreign(['tenant_id', 'venue_id'])->references(['tenant_id', 'id'])->on('venues')->cascadeOnDelete();
            $table->foreign(['tenant_id', 'customer_id'])->references(['tenant_id', 'id'])->on('customers')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        foreach (['event_bookings', 'venues', 'feedback', 'coupons', 'loyalty_transactions', 'customers'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
