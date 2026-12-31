<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 3 — cloud-side LAN / offline-sync scaffolding (spec §47–51).
 *
 * This is the CLOUD side only: device enrollment, a durable sync-event inbox with
 * idempotent ingestion, and signed time-limited entitlement leases. It provides
 * the stable interfaces the on-premise edge service will call. The on-premise
 * edge binary itself and physical-hardware acceptance are a separate, device-
 * dependent effort and are NOT delivered here.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pos_devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('outlet_id')->nullable();
            $table->string('name');
            $table->string('type')->default('pos'); // pos|kds|bar|waiter|printer|kiosk
            $table->string('device_uid', 64);
            $table->string('enrollment_token', 80);
            $table->string('status')->default('active'); // active|revoked
            // Connection/sync state surfaced to operators (§49).
            $table->string('sync_state')->default('online'); // online|local_connected|offline|synchronizing|sync_failed|action_required
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'device_uid']);
            $table->foreign(['tenant_id', 'outlet_id'])
                ->references(['tenant_id', 'id'])->on('outlets')->cascadeOnDelete();
        });

        Schema::create('sync_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('pos_device_id');
            $table->string('event_uid', 80);      // globally-unique local event id
            $table->unsignedBigInteger('local_seq')->default(0);
            $table->string('type');                // order.created|payment.captured|stock.moved|...
            $table->json('payload')->nullable();
            $table->string('status')->default('accepted'); // accepted|duplicate|quarantined
            $table->string('note')->nullable();
            $table->timestamp('occurred_at')->nullable();
            $table->timestamp('received_at')->useCurrent();
            $table->timestamps();

            // Idempotency: a replayed event id is a no-op (§49 no duplicate sales/payments).
            $table->unique(['tenant_id', 'event_uid']);
            $table->index(['tenant_id', 'pos_device_id']);
            $table->foreign(['tenant_id', 'pos_device_id'])
                ->references(['tenant_id', 'id'])->on('pos_devices')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sync_events');
        Schema::dropIfExists('pos_devices');
    }
};
