<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 3 — QR table ordering (spec §31). Guest-submitted orders can be made to
 * wait for waiter approval before they fire to the kitchen (`requires_approval`),
 * and each guest submission carries a key so a double-tap / retried POST cannot
 * create duplicate items (`qr_order_submissions`).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->boolean('requires_approval')->default(false)->after('status');
        });

        Schema::create('qr_order_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('order_id');
            $table->string('submission_key', 64);
            $table->timestamps();

            $table->unique(['tenant_id', 'submission_key']);
            $table->foreign(['tenant_id', 'order_id'])
                ->references(['tenant_id', 'id'])->on('orders')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('qr_order_submissions');

        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn('requires_approval');
        });
    }
};
