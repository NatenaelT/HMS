<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Typed no-code configuration engine: draft -> validated -> published ->
 * superseded, with version history and rollback. Publishing config never
 * requires a deploy (ADM-06, §5 CMS, AT-08).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settings_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('key');   // typed setting key e.g. "tax.vat_rule"
            $table->unsignedInteger('version');
            $table->string('state')->default('draft'); // draft|published|superseded
            $table->json('value');
            $table->unsignedBigInteger('author_id')->nullable();
            $table->string('reason')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'key', 'version'], 'settings_version_unique');
            $table->index(['tenant_id', 'key', 'state']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('settings_versions');
    }
};
