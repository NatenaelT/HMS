<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Commercial model: versioned plans, feature catalogue, capacity meters, plan
 * limits, subscriptions and idempotent usage metering. Prices/limits are data,
 * never hard-coded (PLT-02/08/09, §4 capacity monetization, AT-02/08/17).
 */
return new class extends Migration
{
    public function up(): void
    {
        // Feature catalogue (platform-global). Flags gate entitled modules.
        Schema::create('feature_catalog', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();  // e.g. "pos", "kds", "pms"
            $table->string('name');
            $table->string('description')->nullable();
            $table->timestamps();
        });

        // Capacity meter catalogue (typed dimensions): rooms, outlets, devices...
        Schema::create('capacity_meters', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();  // e.g. "rooms", "pos_devices"
            $table->string('name');
            $table->string('unit')->default('count');
            $table->timestamps();
        });

        Schema::create('plans', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();  // e.g. "restaurant_lite"
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // Immutable published versions; subscribers keep their contracted version.
        Schema::create('plan_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_id')->constrained('plans')->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->string('currency', 3)->default('ETB');
            $table->unsignedBigInteger('price_minor')->default(0); // integer minor units
            $table->string('billing_period')->default('monthly');  // monthly|quarterly|annual
            $table->unsignedInteger('trial_days')->default(0);
            $table->string('state')->default('draft'); // draft|published|retired
            $table->timestamp('effective_at')->nullable();
            $table->timestamps();

            $table->unique(['plan_id', 'version']);
        });

        Schema::create('plan_version_features', function (Blueprint $table) {
            $table->foreignId('plan_version_id')->constrained('plan_versions')->cascadeOnDelete();
            $table->foreignId('feature_id')->constrained('feature_catalog')->cascadeOnDelete();
            $table->primary(['plan_version_id', 'feature_id']);
        });

        Schema::create('plan_version_limits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_version_id')->constrained('plan_versions')->cascadeOnDelete();
            $table->foreignId('capacity_meter_id')->constrained('capacity_meters')->cascadeOnDelete();
            $table->unsignedBigInteger('soft_limit')->nullable(); // warn
            $table->unsignedBigInteger('hard_limit')->nullable(); // block (null = unlimited)
            $table->timestamps();

            $table->unique(['plan_version_id', 'capacity_meter_id']);
        });

        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('plan_version_id')->constrained('plan_versions');
            // trial|active|grace|restricted|suspended|canceled|expired (SRS §2.1)
            $table->string('state')->default('trial');
            $table->timestamp('trial_ends_at')->nullable();
            $table->timestamp('current_period_end')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'state']);
        });

        // Negotiated per-tenant overrides with effective date/actor/reason (§4).
        Schema::create('subscription_limit_overrides', function (Blueprint $table) {
            $table->id();
            $table->foreignId('subscription_id')->constrained('subscriptions')->cascadeOnDelete();
            $table->foreignId('capacity_meter_id')->constrained('capacity_meters')->cascadeOnDelete();
            $table->unsignedBigInteger('soft_limit')->nullable();
            $table->unsignedBigInteger('hard_limit')->nullable();
            $table->timestamp('effective_at')->nullable();
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('reason')->nullable();
            $table->timestamps();
        });

        // Idempotent usage metering: a unique source_key is counted exactly once
        // even if an event is retried (PLT-09 "same event replay counts once").
        Schema::create('usage_meter_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('capacity_meter_id')->constrained('capacity_meters')->cascadeOnDelete();
            $table->string('source_key'); // idempotency key per logical event
            $table->bigInteger('quantity')->default(1);
            $table->timestamp('occurred_at')->useCurrent();
            $table->timestamps();

            $table->unique(['tenant_id', 'capacity_meter_id', 'source_key'], 'usage_event_idempotent');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('usage_meter_events');
        Schema::dropIfExists('subscription_limit_overrides');
        Schema::dropIfExists('subscriptions');
        Schema::dropIfExists('plan_version_limits');
        Schema::dropIfExists('plan_version_features');
        Schema::dropIfExists('plan_versions');
        Schema::dropIfExists('plans');
        Schema::dropIfExists('capacity_meters');
        Schema::dropIfExists('feature_catalog');
    }
};
