<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Customer support centre (spec §29). A tenant raises tickets to Betanor
 * support; platform staff triage, respond (with optional internal notes),
 * assign, resolve against an SLA target, and the tenant rates the resolution.
 * Tenant-owned and fail-closed scoped — platform staff reach tenant tickets
 * only through audited cross-tenant reads, never by a browser-supplied id.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('support_tickets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('reference')->unique();
            $table->string('subject');
            $table->string('category')->default('general'); // general|billing|technical|feature|other
            $table->string('priority')->default('normal');  // low|normal|high|urgent
            $table->string('status')->default('open');       // open|pending|resolved|closed
            $table->text('description');
            $table->foreignId('requester_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('assignee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('first_response_at')->nullable();
            $table->timestamp('sla_due_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->unsignedTinyInteger('satisfaction_rating')->nullable(); // 1..5
            $table->string('satisfaction_comment')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'status']);
        });

        Schema::create('support_ticket_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('support_ticket_id')->constrained('support_tickets')->cascadeOnDelete();
            $table->foreignId('author_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('author_type');                   // tenant|platform
            $table->text('body');
            // Internal notes are visible to platform staff only, never to the tenant.
            $table->boolean('is_internal')->default(false);
            $table->timestamps();

            $table->index(['tenant_id', 'support_ticket_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('support_ticket_messages');
        Schema::dropIfExists('support_tickets');
    }
};
