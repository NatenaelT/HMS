<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 6 — Public portal tokens (WEB-03/06). A reservation carries an
 * unguessable public token so a guest can view only their own booking (never by
 * incrementing an id); an outlet carries a menu token so a QR resolves exactly
 * one outlet's digital menu.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->string('public_token', 64)->nullable()->after('confirmation_number');
            $table->index(['tenant_id', 'public_token'], 'reservation_public_token_idx');
        });

        Schema::table('outlets', function (Blueprint $table) {
            $table->string('menu_token', 64)->nullable()->after('status');
            $table->index(['menu_token'], 'outlet_menu_token_idx');
        });
    }

    public function down(): void
    {
        Schema::table('reservations', function (Blueprint $table) {
            $table->dropIndex('reservation_public_token_idx');
            $table->dropColumn('public_token');
        });

        Schema::table('outlets', function (Blueprint $table) {
            $table->dropIndex('outlet_menu_token_idx');
            $table->dropColumn('menu_token');
        });
    }
};
