<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Platform staff: users may hold platform (control-plane) roles independently
 * of any tenant membership. Also adds an MFA flag for privileged roles (NFR-02).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('is_platform_staff')->default(false)->after('password');
            $table->boolean('mfa_enabled')->default(false)->after('is_platform_staff');
        });

        Schema::create('platform_role_user', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('role_id')->constrained('roles')->cascadeOnDelete();
            $table->primary(['user_id', 'role_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_role_user');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['is_platform_staff', 'mfa_enabled']);
        });
    }
};
