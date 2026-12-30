<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Central ERP Module Registry (Phase 1 brief §8). Platform-global, admin-managed
 * catalogue of the ~50 hospitality ERP modules. Registering a module here must
 * NOT require changes to the subscription/entitlement code: a module optionally
 * links to a feature_catalog flag (`feature_key`) which is what packages grant.
 * Modules with no feature flag are roadmap items — catalogued, never sellable or
 * exposed as functional (brief §8, §21).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('erp_modules', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();               // e.g. "pms", "pos"
            $table->string('category');                     // hotel_operations|restaurant_operations|finance_erp|guest_experience|hr_compliance|digital_admin
            $table->string('name_en');
            $table->string('name_am');                      // Amharic (editable)
            $table->text('description')->nullable();
            $table->string('icon')->nullable();             // heroicon-style name
            $table->unsignedInteger('menu_position')->default(0);
            $table->string('version')->default('1.0');
            // availability on the commercial catalogue
            $table->string('availability_status')->default('available'); // available|unavailable
            // engineering lifecycle (brief §8 release statuses)
            $table->string('release_status')->default('planned'); // planned|under_development|testing|beta|production_ready|deprecated|disabled
            $table->string('implementation_status')->default('not_started'); // not_started|in_progress|implemented
            // entitlement link: the feature flag a subscription grants to unlock this module (nullable = roadmap)
            $table->string('feature_key')->nullable();
            // optional add-on price in integer minor units (brief §8 "optional add-on pricing")
            $table->unsignedBigInteger('addon_price_minor')->nullable();
            $table->string('currency', 3)->default('ETB');
            // available permission action keys for this module (brief §8 + §20 matrix)
            $table->json('permissions')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['category', 'sort_order']);
            $table->index('release_status');
        });

        // Module dependencies (brief §8 + §30 "module dependencies" entity).
        Schema::create('erp_module_dependencies', function (Blueprint $table) {
            $table->foreignId('module_id')->constrained('erp_modules')->cascadeOnDelete();
            $table->foreignId('depends_on_module_id')->constrained('erp_modules')->cascadeOnDelete();
            $table->primary(['module_id', 'depends_on_module_id'], 'erp_module_dep_pk');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('erp_module_dependencies');
        Schema::dropIfExists('erp_modules');
    }
};
