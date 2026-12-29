<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 11 — editable public-site content (WEB CMS). Each tenant can author
 * localized content blocks (slug + locale) shown on the public portal on top of
 * the fixed templates. Only 'published' rows are ever rendered publicly; drafts
 * stay private to the console. Tenant-isolated.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cms_pages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('slug');             // home|about|policies|...
            $table->string('locale', 12);
            $table->string('title')->nullable();
            $table->text('body')->nullable();
            $table->string('status')->default('draft'); // draft|published
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'slug', 'locale'], 'cms_page_unique');
            $table->index(['tenant_id', 'status'], 'cms_page_status_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cms_pages');
    }
};
