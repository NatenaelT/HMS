<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * VIP Guest Management module (brief §8 registry code `vip_guest`). Benchmarks
 * the VIP/guest-recognition tooling in hospitality suites: a profile per VIP
 * with a tier, stored preferences and an arrival-alert flag, plus a dated note
 * log. Tenant-owned (NFR-01).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vip_guests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->string('tier', 20)->default('silver'); // silver|gold|platinum|diamond
            $table->text('preferences')->nullable();
            $table->boolean('alert_on_arrival')->default(true);
            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->unique(['tenant_id', 'id'], 'vip_guest_tenant_id_unique');
            $table->index(['tenant_id', 'tier'], 'vip_guest_tier_idx');
        });

        Schema::create('vip_guest_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('vip_guest_id');
            $table->string('body', 500);
            $table->string('author')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'id'], 'vip_guest_note_tenant_id_unique');

            $table->foreign(['tenant_id', 'vip_guest_id'])
                ->references(['tenant_id', 'id'])
                ->on('vip_guests')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vip_guest_notes');
        Schema::dropIfExists('vip_guests');
    }
};
