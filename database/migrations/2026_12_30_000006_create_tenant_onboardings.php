<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tenant onboarding progress (brief §16). One row per tenant tracks which guided
 * first-run steps have been completed or skipped. Most steps are detected from
 * real data; this record persists the manual acknowledgements and lets an owner
 * save progress and finish later. Tenant-owned, composite-FK isolated.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_onboardings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->json('steps')->nullable();     // manual overrides: { stepKey: 'done'|'skipped' }
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('dismissed_at')->nullable();
            $table->timestamps();

            $table->unique('tenant_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_onboardings');
    }
};
