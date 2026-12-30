<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * In-app notifications (brief §28). One row per recipient so read/unread is
 * per-user. A notification may be tenant-scoped (tenant_id set) or platform-level
 * (tenant_id null). Read state is tracked by read_at; the body carries a type
 * and level for display and an optional link/payload.
 *
 * Named app_notifications to avoid colliding with Laravel's own notifications.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('app_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->unsignedBigInteger('tenant_id')->nullable();
            $table->string('type', 60);              // subscription, provisioning, security, announcement, ...
            $table->string('level', 20)->default('info'); // info|success|warning|security
            $table->string('title');
            $table->text('body')->nullable();
            $table->string('link')->nullable();
            $table->json('data')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'read_at']);
            $table->index(['tenant_id']);
            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('app_notifications');
    }
};
