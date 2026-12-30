<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * No-code package builder fields (brief §9). Additive only — every new column is
 * nullable or defaulted so existing plan versions and subscriber contracts are
 * untouched. Multi-period pricing, setup fee, renewal grace, premium support,
 * target business types, sort order, and an optional/included flag per module.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plans', function (Blueprint $table) {
            $table->text('description')->nullable()->after('name');
            $table->json('target_business_types')->nullable()->after('description');
            $table->unsignedInteger('sort_order')->default(0)->after('is_active');
        });

        Schema::table('plan_versions', function (Blueprint $table) {
            // price_minor remains the monthly price (back-compat). Add the others.
            $table->unsignedBigInteger('quarterly_price_minor')->nullable()->after('price_minor');
            $table->unsignedBigInteger('annual_price_minor')->nullable()->after('quarterly_price_minor');
            $table->unsignedBigInteger('setup_fee_minor')->default(0)->after('annual_price_minor');
            $table->unsignedInteger('grace_days')->default(0)->after('trial_days');
            $table->boolean('premium_support')->default(false)->after('grace_days');
        });

        Schema::table('plan_version_features', function (Blueprint $table) {
            // false = included in the package; true = optional add-on module.
            $table->boolean('is_optional')->default(false)->after('feature_id');
        });
    }

    public function down(): void
    {
        Schema::table('plan_version_features', function (Blueprint $table) {
            $table->dropColumn('is_optional');
        });

        Schema::table('plan_versions', function (Blueprint $table) {
            $table->dropColumn([
                'quarterly_price_minor', 'annual_price_minor',
                'setup_fee_minor', 'grace_days', 'premium_support',
            ]);
        });

        Schema::table('plans', function (Blueprint $table) {
            $table->dropColumn(['description', 'target_business_types', 'sort_order']);
        });
    }
};
