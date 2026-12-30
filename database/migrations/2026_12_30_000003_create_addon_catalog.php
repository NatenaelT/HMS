<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Independent add-on catalogue (brief §10). Platform-global, admin-managed
 * monetizable extras: extra capacity, optional modules, services. Price is in
 * integer minor units. Add-ons may be restricted to specific packages via the
 * addon_plan pivot, and may top up a capacity meter or unlock a module feature.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('addons', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('name');
            $table->text('description')->nullable();
            // staff|rooms|branches|pos|storage|module|analytics|local_server|printer|support|training|other
            $table->string('category');
            $table->unsignedBigInteger('price_minor');
            $table->string('currency', 3)->default('ETB');
            $table->string('unit')->nullable();                 // e.g. "per employee / month"
            $table->unsignedInteger('default_quantity')->default(1);
            $table->string('billing_frequency')->default('monthly'); // monthly|quarterly|annual|one_time
            $table->string('feature_key')->nullable();          // module add-ons: unlocks this entitlement flag
            $table->string('capacity_meter_key')->nullable();   // capacity add-ons: tops up this meter
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['category', 'sort_order']);
        });

        // Applicable packages (null applicability = available to all packages).
        Schema::create('addon_plan', function (Blueprint $table) {
            $table->foreignId('addon_id')->constrained('addons')->cascadeOnDelete();
            $table->foreignId('plan_id')->constrained('plans')->cascadeOnDelete();
            $table->primary(['addon_id', 'plan_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('addon_plan');
        Schema::dropIfExists('addons');
    }
};
