<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * RBAC + append-only audit. Permission = role + action + resource + scope,
 * layered with entitlement + quota checks elsewhere. Deny by default
 * (SRS §3.1, ADM-02/03, NFR-03/05).
 */
return new class extends Migration
{
    public function up(): void
    {
        // Static catalogue of atomic permissions (seeded, not user-editable).
        Schema::create('permissions', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();   // e.g. "translations.publish"
            $table->string('module');          // SaaS|Localization|POS|...
            $table->string('description')->nullable();
            $table->timestamps();
        });

        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            // NULL tenant_id => platform/system role (super admin, billing/support).
            $table->unsignedBigInteger('tenant_id')->nullable();
            $table->string('key');
            $table->string('name');
            $table->boolean('is_system')->default(false); // system roles are not editable
            $table->string('scope_level')->default('tenant'); // platform|tenant|property|outlet
            $table->timestamps();

            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->unique(['tenant_id', 'key']);
        });

        Schema::create('permission_role', function (Blueprint $table) {
            $table->foreignId('role_id')->constrained('roles')->cascadeOnDelete();
            $table->foreignId('permission_id')->constrained('permissions')->cascadeOnDelete();
            $table->primary(['role_id', 'permission_id']);
        });

        // Assigns a role to a membership, optionally scoped to a property/outlet.
        Schema::create('role_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('membership_id')->constrained('memberships')->cascadeOnDelete();
            $table->foreignId('role_id')->constrained('roles')->cascadeOnDelete();
            $table->string('scope_type')->nullable();  // property|outlet|null (tenant-wide)
            $table->unsignedBigInteger('scope_id')->nullable();
            $table->timestamps();

            $table->unique(['membership_id', 'role_id', 'scope_type', 'scope_id'], 'role_assignment_unique');
        });

        // Append-only audit trail (NFR-05). No update/delete in application code.
        Schema::create('audit_events', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tenant_id')->nullable(); // null = platform event
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('action');            // e.g. "translation.published"
            $table->string('resource_type')->nullable();
            $table->string('resource_id')->nullable();
            $table->string('scope')->nullable();
            $table->string('reason')->nullable();
            $table->json('changes')->nullable(); // redacted before/after
            $table->string('correlation_id')->nullable();
            $table->timestamp('occurred_at')->useCurrent();

            $table->index(['tenant_id', 'action']);
            $table->index(['resource_type', 'resource_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_events');
        Schema::dropIfExists('role_assignments');
        Schema::dropIfExists('permission_role');
        Schema::dropIfExists('roles');
        Schema::dropIfExists('permissions');
    }
};
