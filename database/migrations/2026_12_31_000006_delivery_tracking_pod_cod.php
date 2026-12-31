<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 3 — delivery tracking, proof of delivery and cash-on-delivery (spec
 * §38/§39). Adds an unguessable per-order tracking token and a timestamped
 * status-event history for the customer tracking page, proof-of-delivery fields
 * (method + reference + time) and COD reconciliation fields (expected/collected
 * + reconciled time). Tenant-owned with composite tenant-aware FKs.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('delivery_orders', function (Blueprint $table) {
            $table->string('tracking_token', 64)->nullable()->after('reference');
            $table->string('proof_method')->nullable()->after('delivered_at');
            $table->string('proof_reference')->nullable()->after('proof_method');
            $table->timestamp('proved_at')->nullable()->after('proof_reference');
            $table->bigInteger('cod_expected_minor')->nullable()->after('proved_at');
            $table->bigInteger('cod_collected_minor')->nullable()->after('cod_expected_minor');
            $table->timestamp('cod_reconciled_at')->nullable()->after('cod_collected_minor');

            $table->unique(['tenant_id', 'tracking_token']);
        });

        Schema::create('delivery_tracking_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('delivery_order_id');
            $table->string('status', 32);
            $table->string('note')->nullable();
            $table->timestamp('occurred_at')->useCurrent();
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->index(['tenant_id', 'delivery_order_id']);
            $table->foreign(['tenant_id', 'delivery_order_id'])
                ->references(['tenant_id', 'id'])->on('delivery_orders')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('delivery_tracking_events');

        Schema::table('delivery_orders', function (Blueprint $table) {
            $table->dropUnique(['tenant_id', 'tracking_token']);
            $table->dropColumn([
                'tracking_token', 'proof_method', 'proof_reference', 'proved_at',
                'cod_expected_minor', 'cod_collected_minor', 'cod_reconciled_at',
            ]);
        });
    }
};
