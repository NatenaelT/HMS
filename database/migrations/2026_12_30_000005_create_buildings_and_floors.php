<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Business configuration structure (brief §18): a property is subdivided into
 * buildings, and a building into floors. Both are tenant-owned children with a
 * composite tenant-aware foreign key, so a building/floor can never reference a
 * parent in another tenant (same rule as the tenancy kernel, NFR-01).
 *
 * departments/stations already exist (tenancy kernel migration); this slice
 * only adds the two missing levels and a few management columns.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('buildings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('property_id');
            $table->string('name');
            $table->string('code', 40)->nullable();
            $table->string('status')->default('active'); // active|inactive
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->index(['tenant_id', 'status']);

            // Same-tenant FK: a building's property must be in the same tenant.
            $table->foreign(['tenant_id', 'property_id'])
                ->references(['tenant_id', 'id'])
                ->on('properties')
                ->cascadeOnDelete();
        });

        Schema::create('floors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('building_id');
            $table->string('name');
            $table->string('code', 40)->nullable();
            $table->integer('level')->default(0); // 0 = ground, negative = basement
            $table->string('status')->default('active');
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->index(['tenant_id', 'building_id']);

            $table->foreign(['tenant_id', 'building_id'])
                ->references(['tenant_id', 'id'])
                ->on('buildings')
                ->cascadeOnDelete();
        });

        // Management columns for the existing structure tables.
        Schema::table('departments', function (Blueprint $table) {
            $table->string('code', 40)->nullable()->after('name');
            $table->string('status')->default('active')->after('code');
        });

        Schema::table('stations', function (Blueprint $table) {
            $table->string('status')->default('active')->after('type');
        });
    }

    public function down(): void
    {
        Schema::table('stations', function (Blueprint $table) {
            $table->dropColumn('status');
        });
        Schema::table('departments', function (Blueprint $table) {
            $table->dropColumn(['code', 'status']);
        });
        Schema::dropIfExists('floors');
        Schema::dropIfExists('buildings');
    }
};
