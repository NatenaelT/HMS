<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Platform marketing CMS (brief §15) for hospitality.betanor.et. Platform-global
 * pages (no tenant_id) in English and Amharic, with draft/publish and a
 * published snapshot so a publish can be rolled back. SEO metadata per page.
 * Pricing is NOT stored here — the public pricing page reads published plan
 * records, never a hardcoded price.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_cms_pages', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 80);
            $table->string('locale', 5)->default('en');
            $table->string('title');
            $table->text('body')->nullable();          // working copy (draft)
            $table->text('published_body')->nullable(); // last published snapshot (rollback)
            $table->string('meta_description', 300)->nullable();
            $table->string('status', 20)->default('draft'); // draft|published
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamp('published_at')->nullable();
            $table->timestamps();

            $table->unique(['slug', 'locale']);
            $table->index(['status', 'locale']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_cms_pages');
    }
};
