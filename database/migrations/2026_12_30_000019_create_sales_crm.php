<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Betanor's own sales CRM (spec §27, §28). PLATFORM-GLOBAL — this is Betanor's
 * commercial pipeline, deliberately separate from the per-tenant guest CRM, so
 * these tables carry no tenant_id. Pipeline: lead -> opportunity -> quotation /
 * contract -> won -> provisioned tenant. Money is integer minor units.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_leads', function (Blueprint $table) {
            $table->id();
            $table->string('company_name');
            $table->string('contact_name')->nullable();
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->string('industry')->nullable();
            $table->string('source')->nullable();          // website|referral|event|outbound|other
            // new|contacted|qualified|disqualified|converted
            $table->string('status')->default('new');
            $table->text('notes')->nullable();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('qualified_at')->nullable();
            $table->timestamps();

            $table->index('status');
        });

        Schema::create('sales_opportunities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lead_id')->constrained('sales_leads')->cascadeOnDelete();
            $table->string('name');
            // prospecting|quotation|negotiation|won|lost
            $table->string('stage')->default('prospecting');
            $table->unsignedBigInteger('estimated_value_minor')->default(0);
            $table->string('currency', 3)->default('ETB');
            $table->foreignId('plan_version_id')->nullable()->constrained('plan_versions')->nullOnDelete();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            // Set once the won opportunity is converted into a live tenant.
            $table->foreignId('tenant_id')->nullable()->constrained('tenants')->nullOnDelete();
            $table->string('lost_reason')->nullable();
            $table->timestamp('won_at')->nullable();
            $table->timestamp('lost_at')->nullable();
            $table->timestamps();

            $table->index('stage');
        });

        Schema::create('sales_quotations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('opportunity_id')->constrained('sales_opportunities')->cascadeOnDelete();
            $table->string('reference')->unique();
            // draft|sent|accepted|rejected|expired
            $table->string('status')->default('draft');
            $table->json('line_items');                    // snapshot: [{label, qty, unit_minor, total_minor}]
            $table->unsignedBigInteger('subtotal_minor')->default(0);
            $table->unsignedBigInteger('discount_minor')->default(0);
            $table->unsignedBigInteger('total_minor')->default(0);
            $table->string('currency', 3)->default('ETB');
            $table->date('valid_until')->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
        });

        Schema::create('sales_contracts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('opportunity_id')->constrained('sales_opportunities')->cascadeOnDelete();
            $table->foreignId('quotation_id')->nullable()->constrained('sales_quotations')->nullOnDelete();
            $table->string('reference')->unique();
            // draft|sent|signed|active|terminated
            $table->string('status')->default('draft');
            $table->unsignedBigInteger('value_minor')->default(0);
            $table->string('currency', 3)->default('ETB');
            $table->date('term_start')->nullable();
            $table->date('term_end')->nullable();
            $table->string('attachment_path')->nullable();
            $table->text('terms')->nullable();
            $table->timestamp('signed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_contracts');
        Schema::dropIfExists('sales_quotations');
        Schema::dropIfExists('sales_opportunities');
        Schema::dropIfExists('sales_leads');
    }
};
