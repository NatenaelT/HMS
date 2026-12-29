<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 9 — deposits held against a reservation or an event booking. A deposit
 * row records the required amount and current status; each payment/refund is an
 * idempotent transaction so the paid balance is Σ transactions. Payments post to
 * the finance subledger as a 'Deposits held' liability (not revenue) until the
 * stay/event consumes them. Holder is addressed by (type, id) so one table
 * serves both PMS and events without foreign Eloquent reaching across modules.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('deposits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('holder_type');      // reservation|event_booking
            $table->unsignedBigInteger('holder_id');
            $table->unsignedBigInteger('required_minor')->default(0);
            $table->string('status')->default('pending'); // pending|partial|held|released|refunded
            $table->timestamps();
            $table->unique(['tenant_id', 'holder_type', 'holder_id'], 'deposit_holder_unique');
            $table->unique(['tenant_id', 'id'], 'deposit_tenant_id_unique');
        });

        Schema::create('deposit_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('deposit_id');
            $table->bigInteger('amount_minor');  // signed: payment > 0, refund/release < 0
            $table->string('type');              // payment|refund|release
            $table->string('method')->nullable(); // cash|card_ref|mobile|bank
            $table->string('source_key');
            $table->timestamp('occurred_at')->useCurrent();
            $table->timestamps();
            $table->unique(['tenant_id', 'source_key'], 'deposit_txn_idempotent');
            $table->index(['tenant_id', 'deposit_id'], 'deposit_txn_deposit_idx');
            $table->foreign(['tenant_id', 'deposit_id'])->references(['tenant_id', 'id'])->on('deposits')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('deposit_transactions');
        Schema::dropIfExists('deposits');
    }
};
