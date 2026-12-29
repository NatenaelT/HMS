<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Platform-owned branding policy per tenant: which preset themes the tenant may
 * choose, and an optional platform override that wins over the tenant's own
 * branding (the platform admin can set or lock a tenant's look). Tenant
 * self-service branding itself lives in the versioned config engine
 * (settings_versions, key "branding"); this column is the control-plane side.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->json('branding_policy')->nullable()->after('brand');
        });
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn('branding_policy');
        });
    }
};
