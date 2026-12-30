<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 2 slice 5 — renewal reminder ledger (spec §17, §34).
 *
 * One row per (subscription, period end, lead-time) so a reminder is sent exactly
 * once even if the daily job runs repeatedly. Tenant-owned.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscription_reminders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('subscription_id')->constrained('subscriptions')->cascadeOnDelete();
            $table->unsignedInteger('days_before');
            $table->timestamp('period_end');
            $table->timestamp('sent_at')->useCurrent();
            $table->timestamps();

            $table->unique(['subscription_id', 'period_end', 'days_before'], 'reminder_once');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_reminders');
    }
};
