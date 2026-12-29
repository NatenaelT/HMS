<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tenant-managed English/Amharic localisation. Betanor ships a reviewed base
 * catalogue (stable keys); each tenant stores versioned overrides per locale,
 * isolated from other tenants and from the global base (LOC-01..12, AT-23/24,
 * NFR-23). utf8mb4 throughout for Ethiopic glyphs (LOC-09).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('locales', function (Blueprint $table) {
            $table->string('code', 5)->primary(); // en, am
            $table->string('name');
            $table->string('native_name')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // Stable application keys (never translated identifiers) (LOC-01).
        Schema::create('base_translation_keys', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();  // e.g. "pos.send_to_kitchen"
            $table->string('module');         // grouping for the editor (LOC-03)
            $table->boolean('is_protected')->default(false); // cannot be overridden (LOC-12)
            $table->timestamps();
        });

        Schema::create('base_translation_values', function (Blueprint $table) {
            $table->id();
            $table->foreignId('base_translation_key_id')->constrained('base_translation_keys')->cascadeOnDelete();
            $table->string('locale', 5);
            $table->text('value');
            $table->timestamps();

            $table->unique(['base_translation_key_id', 'locale'], 'base_value_unique');
        });

        // One version row per tenant+locale draft/publish cycle (LOC-04).
        Schema::create('tenant_translation_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('locale', 5);
            $table->unsignedInteger('version');
            // draft|published|superseded (SRS §6.1 Configuration)
            $table->string('state')->default('draft');
            $table->unsignedBigInteger('author_id')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'locale', 'version'], 'ttv_unique');
            $table->index(['tenant_id', 'locale', 'state']);
        });

        Schema::create('tenant_translation_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_translation_version_id')->constrained('tenant_translation_versions')->cascadeOnDelete();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('locale', 5);
            $table->string('key');
            $table->text('value');
            $table->timestamps();

            // tenant + locale + key + version uniqueness (LOC-04).
            $table->unique(
                ['tenant_translation_version_id', 'key'],
                'tte_unique'
            );
            $table->index(['tenant_id', 'locale', 'key']);
        });

        Schema::create('user_locale_preferences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('locale', 5);
            $table->timestamps();

            $table->unique(['user_id', 'tenant_id'], 'ulp_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_locale_preferences');
        Schema::dropIfExists('tenant_translation_entries');
        Schema::dropIfExists('tenant_translation_versions');
        Schema::dropIfExists('base_translation_values');
        Schema::dropIfExists('base_translation_keys');
        Schema::dropIfExists('locales');
    }
};
