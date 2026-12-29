<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Hostname registry + edge/device inventory. A verified host maps to one stable
 * tenant; the host is a routing hint, never authorization (DOM-01..05, EDGE-01/10).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('domains', function (Blueprint $table) {
            $table->id();
            // NULL tenant_id for platform/billing hosts.
            $table->unsignedBigInteger('tenant_id')->nullable();
            $table->string('host')->unique();
            // platform_admin|billing|tenant
            $table->string('type')->default('tenant');
            // requested|dns_pending|tls_pending|active|failed|retired (DOM-02)
            $table->string('status')->default('active');
            $table->timestamps();

            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->index(['status']);
        });

        Schema::create('edge_sites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('property_id')->nullable();
            $table->string('name');
            $table->string('local_host')->nullable(); // trusted LAN HTTPS endpoint
            $table->string('status')->default('enrolled'); // enrolled|active|revoked
            $table->string('cert_fingerprint')->nullable();
            $table->timestamp('last_sync_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->index(['tenant_id', 'status']);
        });

        Schema::create('device_enrollments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('edge_site_id')->nullable();
            // pos|handheld|kds|kiosk|printer|scanner|cash_drawer (EDGE-10)
            $table->string('type');
            $table->string('name');
            $table->string('key_fingerprint')->nullable();
            $table->string('status')->default('enrolled'); // enrolled|active|revoked
            $table->timestamps();

            $table->foreign(['tenant_id', 'edge_site_id'])
                ->references(['tenant_id', 'id'])
                ->on('edge_sites')
                ->cascadeOnDelete();
            $table->index(['tenant_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('device_enrollments');
        Schema::dropIfExists('edge_sites');
        Schema::dropIfExists('domains');
    }
};
