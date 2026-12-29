<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 3 — Hotel PMS (PMS-01..12). Rooms, rate plans, guests, reservations,
 * folios + postings, per-property business dates, night audit and housekeeping.
 * All tenant-owned with composite tenant-aware FKs. Money is integer minor
 * units; reservations snapshot the quoted rate and tax (PMS-03/04). Folio
 * postings carry an idempotency source_key so a replay posts once (PMS-08/10).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('room_types', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('property_id');
            $table->string('name');
            $table->string('code')->nullable();
            $table->unsignedBigInteger('base_rate_minor');     // nightly, snapshot source
            $table->unsignedInteger('default_occupancy')->default(2);
            $table->unsignedInteger('max_occupancy')->default(2);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['tenant_id', 'id']);
            $table->foreign(['tenant_id', 'property_id'])->references(['tenant_id', 'id'])->on('properties')->cascadeOnDelete();
        });

        Schema::create('rooms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('property_id');
            $table->unsignedBigInteger('room_type_id');
            $table->string('number');
            $table->string('floor')->nullable();
            $table->string('status')->default('vacant');        // vacant|occupied
            $table->string('housekeeping_status')->default('clean'); // clean|dirty|inspected
            $table->timestamps();
            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'property_id', 'number']);
            $table->foreign(['tenant_id', 'property_id'])->references(['tenant_id', 'id'])->on('properties')->cascadeOnDelete();
            $table->foreign(['tenant_id', 'room_type_id'])->references(['tenant_id', 'id'])->on('room_types')->cascadeOnDelete();
        });

        // Out-of-order blocks (PMS-01): a room cannot be booked for these dates.
        Schema::create('room_out_of_order', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('room_id');
            $table->date('start_date');
            $table->date('end_date'); // exclusive
            $table->string('reason')->nullable();
            $table->timestamps();
            $table->foreign(['tenant_id', 'room_id'])->references(['tenant_id', 'id'])->on('rooms')->cascadeOnDelete();
        });

        Schema::create('rate_plans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('room_type_id');
            $table->string('name');
            $table->unsignedBigInteger('rate_minor');
            $table->date('start_date')->nullable();   // seasonal window
            $table->date('end_date')->nullable();
            $table->unsignedInteger('min_stay')->default(1);
            $table->unsignedInteger('priority')->default(0); // higher wins on overlap
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['tenant_id', 'id']);
            $table->foreign(['tenant_id', 'room_type_id'])->references(['tenant_id', 'id'])->on('room_types')->cascadeOnDelete();
        });

        Schema::create('guests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('phone')->nullable();
            $table->string('id_document')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'id']);
        });

        Schema::create('reservations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('property_id');
            $table->unsignedBigInteger('room_type_id');
            $table->unsignedBigInteger('room_id')->nullable();   // assigned at booking/check-in
            $table->unsignedBigInteger('guest_id')->nullable();
            $table->string('confirmation_number');
            $table->string('source')->default('direct');         // direct|walk_in|corporate|group|channel
            $table->string('status')->default('confirmed');      // hold|confirmed|checked_in|checked_out|cancelled|no_show
            $table->date('arrival_date');
            $table->date('departure_date');                      // exclusive (night count = departure - arrival)
            $table->unsignedInteger('adults')->default(1);
            $table->unsignedBigInteger('rate_minor');            // snapshot nightly rate
            $table->unsignedInteger('tax_rate_bps')->default(0); // snapshot tax rule
            $table->unsignedBigInteger('deposit_minor')->default(0);
            $table->string('rate_plan_label')->nullable();
            $table->timestamp('hold_expires_at')->nullable();
            $table->timestamp('checked_in_at')->nullable();
            $table->timestamp('checked_out_at')->nullable();
            $table->string('notes')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'confirmation_number']);
            $table->index(['tenant_id', 'room_id', 'arrival_date', 'departure_date']);
            $table->index(['tenant_id', 'status']);
            $table->foreign(['tenant_id', 'property_id'])->references(['tenant_id', 'id'])->on('properties')->cascadeOnDelete();
            $table->foreign(['tenant_id', 'room_type_id'])->references(['tenant_id', 'id'])->on('room_types')->cascadeOnDelete();
            $table->foreign(['tenant_id', 'room_id'])->references(['tenant_id', 'id'])->on('rooms')->cascadeOnDelete();
            $table->foreign(['tenant_id', 'guest_id'])->references(['tenant_id', 'id'])->on('guests')->cascadeOnDelete();
        });

        Schema::create('folios', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('reservation_id');
            $table->string('status')->default('open'); // open|closed
            $table->bigInteger('balance_minor')->default(0); // charges positive, payments negative
            $table->timestamp('closed_at')->nullable();
            $table->timestamps();
            $table->unique(['tenant_id', 'id']);
            $table->unique(['tenant_id', 'reservation_id']);
            $table->foreign(['tenant_id', 'reservation_id'])->references(['tenant_id', 'id'])->on('reservations')->cascadeOnDelete();
        });

        Schema::create('folio_postings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('folio_id');
            $table->string('type');                 // room_charge|tax|service|pos_charge|payment|adjustment|deposit
            $table->string('description');
            $table->bigInteger('amount_minor');      // signed: charge > 0, payment/credit < 0
            $table->date('business_date');
            $table->string('source_key');            // idempotency (nightly key, payment ref, pos tx)
            $table->timestamp('posted_at')->useCurrent();
            $table->timestamps();
            // A replayed source posts once (PMS-08/10, AT-04).
            $table->unique(['tenant_id', 'source_key'], 'folio_posting_idempotent');
            $table->foreign(['tenant_id', 'folio_id'])->references(['tenant_id', 'id'])->on('folios')->cascadeOnDelete();
        });

        // One accounting day per property (PMS-10). Night audit rolls it forward.
        Schema::create('business_dates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('property_id');
            $table->date('business_date');
            $table->timestamps();
            $table->unique(['tenant_id', 'property_id'], 'business_date_per_property');
            $table->foreign(['tenant_id', 'property_id'])->references(['tenant_id', 'id'])->on('properties')->cascadeOnDelete();
        });

        Schema::create('night_audit_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('property_id');
            $table->date('business_date');
            $table->unsignedInteger('charges_posted')->default(0);
            $table->json('exceptions')->nullable();
            $table->timestamp('ran_at')->useCurrent();
            $table->timestamps();
            // One audit record per property per business date (PMS-10 idempotency).
            $table->unique(['tenant_id', 'property_id', 'business_date'], 'night_audit_once');
            $table->foreign(['tenant_id', 'property_id'])->references(['tenant_id', 'id'])->on('properties')->cascadeOnDelete();
        });

        Schema::create('housekeeping_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('room_id');
            $table->string('type')->default('cleaning'); // cleaning|inspection|maintenance
            $table->string('status')->default('pending'); // pending|in_progress|done
            $table->unsignedBigInteger('reservation_id')->nullable();
            $table->unsignedBigInteger('assigned_to')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->foreign(['tenant_id', 'room_id'])->references(['tenant_id', 'id'])->on('rooms')->cascadeOnDelete();
            $table->foreign(['tenant_id', 'reservation_id'])->references(['tenant_id', 'id'])->on('reservations')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        foreach ([
            'housekeeping_tasks', 'night_audit_runs', 'business_dates', 'folio_postings',
            'folios', 'reservations', 'guests', 'rate_plans', 'room_out_of_order',
            'rooms', 'room_types',
        ] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
