<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Betanor subscription billing via Chapa. Server-side invoice snapshots, unique
 * tx_ref per attempt, durable provider events, idempotent activation. Kept
 * strictly separate from tenant guest/POS payments (BIL-01..09, §4, AT-16).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('billing_invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('plan_version_id')->constrained('plan_versions');
            $table->string('invoice_no')->unique();
            $table->unsignedBigInteger('amount_minor'); // integer minor units
            $table->string('currency', 3)->default('ETB');
            $table->string('status')->default('open'); // open|paid|void
            // Immutable snapshot of plan/price/terms at issue time (BIL-01).
            $table->json('snapshot');
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'status']);
        });

        Schema::create('payment_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('billing_invoice_id')->constrained('billing_invoices')->cascadeOnDelete();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('tx_ref')->unique();          // unique per attempt (BIL-01)
            $table->unsignedBigInteger('amount_minor');
            $table->string('currency', 3)->default('ETB');
            // initiated|pending|confirmed|failed|expired (SRS §6.1 Payment)
            $table->string('status')->default('initiated');
            $table->string('checkout_url')->nullable();
            $table->json('verification')->nullable();     // server verify result
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'status']);
        });

        // Durable inbound provider events (webhooks). Deduplicated by event id so
        // replays create one effect; invalid signatures are recorded, not applied.
        Schema::create('provider_events', function (Blueprint $table) {
            $table->id();
            $table->string('provider')->default('chapa');
            $table->string('event_id')->nullable();
            $table->string('tx_ref')->nullable();
            $table->boolean('signature_valid')->default(false);
            $table->boolean('processed')->default(false);
            $table->json('payload');
            $table->timestamp('received_at')->useCurrent();
            $table->timestamp('processed_at')->nullable();

            // Dedupe key: one provider event id is ingested once (BIL-05, AT-06).
            $table->unique(['provider', 'event_id']);
            $table->index('tx_ref');
        });

        // Signed, time-limited entitlement lease synced to LAN edge (EDGE-05).
        // Phase 1 ships the contract/table; edge runtime is Phase 2.
        Schema::create('entitlement_leases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('edge_site_id')->nullable();
            $table->json('entitlements'); // features + capacity snapshot
            $table->string('signature')->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->timestamp('issued_at')->useCurrent();
            $table->timestamp('expires_at');
            $table->timestamps();

            $table->index(['tenant_id', 'expires_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('entitlement_leases');
        Schema::dropIfExists('provider_events');
        Schema::dropIfExists('payment_attempts');
        Schema::dropIfExists('billing_invoices');
    }
};
