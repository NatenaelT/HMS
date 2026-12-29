<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tenancy kernel: tenant -> property -> outlet -> department/station, plus
 * user memberships. Every tenant-owned child carries tenant_id and uses a
 * composite tenant-aware foreign key so a row can never reference a parent in
 * a different tenant (SRS §3, §7; NFR-01).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenants', function (Blueprint $table) {
            $table->id();
            $table->string('slug')->unique();              // DOM-01 strict slug
            $table->string('name');
            $table->string('legal_name')->nullable();
            $table->string('timezone')->default('Africa/Addis_Ababa');
            $table->string('currency', 3)->default('ETB');
            $table->string('default_locale', 5)->default('en');
            $table->json('enabled_locales')->nullable();     // LOC-02
            $table->json('brand')->nullable();               // logo/colours (ADM-04)
            $table->string('status')->default('active');     // active|suspended|retired
            $table->timestamps();

            $table->index('status');
        });

        Schema::create('properties', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('name');
            $table->string('timezone')->nullable();
            $table->string('status')->default('active');
            $table->timestamps();

            // Composite unique enables same-tenant composite FKs from children.
            $table->unique(['tenant_id', 'id']);
            $table->index(['tenant_id', 'status']);
        });

        Schema::create('outlets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('property_id')->nullable(); // standalone outlets allowed
            $table->string('name');
            $table->string('type')->default('restaurant'); // restaurant|bar|cafe|counter
            $table->string('status')->default('active');
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->index(['tenant_id', 'status']);

            // Same-tenant FK: an outlet's property must belong to the same tenant.
            // (Cascade, not set-null: tenant_id is non-nullable so SET NULL is invalid.)
            $table->foreign(['tenant_id', 'property_id'])
                ->references(['tenant_id', 'id'])
                ->on('properties')
                ->cascadeOnDelete();
        });

        Schema::create('departments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('name');
            $table->timestamps();
            $table->unique(['tenant_id', 'id']);
        });

        Schema::create('stations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('outlet_id')->nullable();
            $table->string('name');
            $table->string('type')->default('kitchen'); // kitchen|bar|service
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->foreign(['tenant_id', 'outlet_id'])
                ->references(['tenant_id', 'id'])
                ->on('outlets')
                ->cascadeOnDelete();
        });

        // Identity is global (users table); membership grants tenant access.
        Schema::create('memberships', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('status')->default('active'); // active|disabled
            $table->string('display_language', 5)->nullable(); // personal preference (LOC-02)
            $table->timestamps();

            $table->unique(['user_id', 'tenant_id']);
            $table->index(['tenant_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('memberships');
        Schema::dropIfExists('stations');
        Schema::dropIfExists('departments');
        Schema::dropIfExists('outlets');
        Schema::dropIfExists('properties');
        Schema::dropIfExists('tenants');
    }
};
