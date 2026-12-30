<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tenant website builder (brief §23): a section-based public page per tenant.
 * Tenant-owned with a composite tenant-aware key. Sections are an ordered JSON
 * list of typed, reusable components; published_sections is the live snapshot so
 * a publish can be rolled back. Booking/ordering/delivery sections only render
 * when the tenant is entitled to the backing service (enforced in the service).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_website_pages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('slug', 80);
            $table->string('locale', 5)->default('en');
            $table->string('page_type', 40)->default('custom');
            $table->string('title');
            $table->json('sections')->nullable();           // working copy (ordered blocks)
            $table->json('published_sections')->nullable();  // live snapshot (rollback)
            $table->string('meta_description', 300)->nullable();
            $table->string('status', 20)->default('draft');  // draft|published
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamp('published_at')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'slug', 'locale']);
            $table->index(['tenant_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_website_pages');
    }
};
