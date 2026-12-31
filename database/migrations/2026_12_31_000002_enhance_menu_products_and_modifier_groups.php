<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 3 — menu/product depth (spec §7) and modifier groups (spec §8).
 *
 * Enriches the MVP `menu_items`/`menu_categories`/`modifiers` with the full
 * product attribute set (bilingual EN/AM, product code, prep cost & time, prep
 * station, unit, dietary/allergens, promo & sold-out, channel eligibility) and
 * introduces modifier groups with required / min / max selection rules linked to
 * items. All tenant-owned with composite tenant-aware FKs. Composite FKs that
 * reference an optional parent use RESTRICT because tenant_id is NOT NULL and so
 * cannot be nulled.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('menu_categories', function (Blueprint $table) {
            $table->string('name_am')->nullable()->after('name');
            $table->unsignedBigInteger('parent_id')->nullable()->after('outlet_id');
            // breakfast|lunch|dinner|beverage|bar|seasonal|event|room_service|delivery|takeaway|promo|all
            $table->string('menu_type')->default('all')->after('name_am');

            $table->index(['tenant_id', 'parent_id']);
            $table->foreign(['tenant_id', 'parent_id'])
                ->references(['tenant_id', 'id'])->on('menu_categories')->restrictOnDelete();
        });

        Schema::table('menu_items', function (Blueprint $table) {
            $table->string('code')->nullable()->after('name');
            $table->string('name_am')->nullable()->after('code');
            $table->text('description')->nullable()->after('name_am');
            $table->text('description_am')->nullable()->after('description');
            $table->unsignedBigInteger('station_id')->nullable()->after('menu_category_id');
            $table->unsignedBigInteger('prep_cost_minor')->default(0)->after('base_price_minor');
            $table->unsignedBigInteger('promo_price_minor')->nullable()->after('prep_cost_minor');
            $table->unsignedInteger('prep_minutes')->nullable()->after('promo_price_minor');
            $table->string('unit')->nullable()->after('prep_minutes');
            $table->string('photo_path')->nullable()->after('unit');
            $table->boolean('service_charge_eligible')->default(true)->after('tax_class');
            $table->boolean('is_sold_out')->default(false)->after('is_available');
            $table->boolean('delivery_eligible')->default(true)->after('is_sold_out');
            $table->boolean('takeaway_eligible')->default(true)->after('delivery_eligible');
            $table->boolean('room_service_eligible')->default(false)->after('takeaway_eligible');
            $table->json('dietary')->nullable()->after('room_service_eligible');
            $table->json('allergens')->nullable()->after('dietary');

            $table->index(['tenant_id', 'station_id']);
            $table->foreign(['tenant_id', 'station_id'])
                ->references(['tenant_id', 'id'])->on('stations')->restrictOnDelete();
        });

        Schema::create('modifier_groups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('outlet_id')->nullable();
            $table->string('name');
            $table->string('name_am')->nullable();
            $table->boolean('is_required')->default(false);
            $table->unsignedInteger('min_select')->default(0);
            $table->unsignedInteger('max_select')->nullable();
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->foreign(['tenant_id', 'outlet_id'])
                ->references(['tenant_id', 'id'])->on('outlets')->cascadeOnDelete();
        });

        Schema::table('modifiers', function (Blueprint $table) {
            $table->unsignedBigInteger('modifier_group_id')->nullable()->after('tenant_id');
            $table->string('name_am')->nullable()->after('name');
            $table->unsignedInteger('sort')->default(0)->after('price_delta_minor');

            $table->index(['tenant_id', 'modifier_group_id']);
            $table->foreign(['tenant_id', 'modifier_group_id'])
                ->references(['tenant_id', 'id'])->on('modifier_groups')->cascadeOnDelete();
        });

        Schema::create('menu_item_modifier_group', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('menu_item_id');
            $table->unsignedBigInteger('modifier_group_id');
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();

            $table->unique(['tenant_id', 'menu_item_id', 'modifier_group_id'], 'mimg_unique');
            $table->foreign(['tenant_id', 'menu_item_id'])
                ->references(['tenant_id', 'id'])->on('menu_items')->cascadeOnDelete();
            $table->foreign(['tenant_id', 'modifier_group_id'])
                ->references(['tenant_id', 'id'])->on('modifier_groups')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('menu_item_modifier_group');

        Schema::table('modifiers', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'modifier_group_id']);
            $table->dropIndex(['tenant_id', 'modifier_group_id']);
            $table->dropColumn(['modifier_group_id', 'name_am', 'sort']);
        });

        Schema::dropIfExists('modifier_groups');

        Schema::table('menu_items', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'station_id']);
            $table->dropIndex(['tenant_id', 'station_id']);
            $table->dropColumn([
                'code', 'name_am', 'description', 'description_am', 'station_id',
                'prep_cost_minor', 'promo_price_minor', 'prep_minutes', 'unit', 'photo_path',
                'service_charge_eligible', 'is_sold_out', 'delivery_eligible',
                'takeaway_eligible', 'room_service_eligible', 'dietary', 'allergens',
            ]);
        });

        Schema::table('menu_categories', function (Blueprint $table) {
            $table->dropForeign(['tenant_id', 'parent_id']);
            $table->dropIndex(['tenant_id', 'parent_id']);
            $table->dropColumn(['name_am', 'parent_id', 'menu_type']);
        });
    }
};
