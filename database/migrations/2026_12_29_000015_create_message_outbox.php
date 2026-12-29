<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 8 — guest messaging outbox (completes CRM-03 end to end). Every outbound
 * message is recorded with the consent decision that governed it; marketing
 * without consent is stored as 'suppressed', never sent. Delivery runs through a
 * clearly-labelled simulator by default — no real email/SMS transport is wired.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('message_outbox', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('customer_id')->nullable();
            $table->string('channel');          // email|sms
            $table->string('category');         // marketing|service
            $table->string('to_address');
            $table->string('subject')->nullable();
            $table->text('body');
            $table->string('status');           // queued|sent|suppressed|failed
            $table->string('reason')->nullable(); // why suppressed/failed
            $table->string('source_key');       // idempotency
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'source_key'], 'message_outbox_idempotent');
            $table->index(['tenant_id', 'status'], 'message_outbox_status_idx');
            $table->foreign(['tenant_id', 'customer_id'])->references(['tenant_id', 'id'])->on('customers')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('message_outbox');
    }
};
