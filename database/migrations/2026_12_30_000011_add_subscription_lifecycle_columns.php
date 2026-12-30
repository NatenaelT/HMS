<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 2 slice 1 — subscription lifecycle (spec §16).
 *
 * Additive, reversible columns supporting the guarded state machine: timestamps
 * for key transitions (activation / cancellation / last change) plus a durable
 * reason. No Phase 1 column is altered or dropped; subscriptions.state stays a
 * string so new states (pending_registration, pending_payment, archived) need no
 * schema change.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->timestamp('activated_at')->nullable()->after('current_period_end');
            $table->timestamp('canceled_at')->nullable()->after('activated_at');
            $table->timestamp('state_changed_at')->nullable()->after('canceled_at');
            $table->string('state_reason')->nullable()->after('state_changed_at');
        });
    }

    public function down(): void
    {
        Schema::table('subscriptions', function (Blueprint $table) {
            $table->dropColumn(['activated_at', 'canceled_at', 'state_changed_at', 'state_reason']);
        });
    }
};
