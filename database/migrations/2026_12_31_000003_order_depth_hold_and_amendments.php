<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 3 — order depth (spec §12): hold/resume and recorded kitchen amendments.
 *
 * `orders.held_at` parks an order (held orders can't be sent to the kitchen until
 * resumed). `kitchen_tickets.kind` + `note` let an amendment or cancellation of
 * an already-sent item be routed as its own recorded change ticket, instead of
 * silently rewriting a previous kitchen instruction (§12).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->timestamp('held_at')->nullable()->after('paid_at');
        });

        Schema::table('kitchen_tickets', function (Blueprint $table) {
            $table->string('kind')->default('order')->after('station_id'); // order|amendment
            $table->string('note')->nullable()->after('kind');
        });
    }

    public function down(): void
    {
        Schema::table('kitchen_tickets', function (Blueprint $table) {
            $table->dropColumn(['kind', 'note']);
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn('held_at');
        });
    }
};
