<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tenant provisioning runs (brief §12). Records each guided provisioning attempt
 * with a lifecycle state and per-step results. A unique source_key makes
 * provisioning idempotent: retrying with the same key never creates a duplicate
 * tenant (AT-08). Platform-global control-plane table (no tenant scope).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_provisionings', function (Blueprint $table) {
            $table->id();
            $table->string('source_key')->unique();           // idempotency key
            $table->foreignId('tenant_id')->nullable()->constrained('tenants')->nullOnDelete();
            $table->string('business_name');
            $table->string('slug')->nullable();
            // pending|processing|completed|failed|retry_required
            $table->string('state')->default('pending');
            $table->json('steps')->nullable();                // step => ok|skipped|failed
            $table->json('payload')->nullable();              // sanitised input for retry (no secrets)
            $table->text('error')->nullable();
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index('state');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_provisionings');
    }
};
