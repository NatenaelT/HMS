<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 2 slice 6 — scheduled package changes (spec §20).
 *
 * Downgrades take effect at the end of the paid period (never mid-period, never
 * by deleting data). A pending change is recorded here and applied by the daily
 * maintenance sweep when its effective date arrives. Tenant-owned.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('scheduled_plan_changes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('subscription_id')->constrained('subscriptions')->cascadeOnDelete();
            $table->foreignId('from_plan_version_id')->constrained('plan_versions');
            $table->foreignId('to_plan_version_id')->constrained('plan_versions');
            $table->string('direction', 16); // downgrade|upgrade
            $table->timestamp('effective_at');
            $table->string('status', 16)->default('pending'); // pending|applied|canceled
            $table->string('reason')->nullable();
            $table->timestamp('applied_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'effective_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('scheduled_plan_changes');
    }
};
