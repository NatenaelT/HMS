<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lets a tenant point their own domain (e.g. www.theirhotel.com) at their site,
 * managed from the admin side. Adds the verification + lifecycle metadata the
 * request -> dns_pending -> tls_pending -> active flow needs (DOM-02). The host
 * still only selects a destination and only when active — it is never
 * authorization, and an unverified host stays fail-closed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('domains', function (Blueprint $table) {
            // Distinguishes a tenant's own custom domain from a platform subdomain.
            $table->boolean('is_custom')->default(false)->after('type');
            // DNS TXT verification token proving the tenant controls the domain.
            $table->string('verification_token')->nullable()->after('status');
            $table->timestamp('dns_verified_at')->nullable()->after('verification_token');
            $table->timestamp('tls_issued_at')->nullable()->after('dns_verified_at');
            $table->timestamp('activated_at')->nullable()->after('tls_issued_at');
            $table->timestamp('last_checked_at')->nullable()->after('activated_at');
            $table->string('last_error')->nullable()->after('last_checked_at');
            $table->unsignedBigInteger('requested_by')->nullable()->after('last_error');
        });
    }

    public function down(): void
    {
        Schema::table('domains', function (Blueprint $table) {
            $table->dropColumn([
                'is_custom', 'verification_token', 'dns_verified_at', 'tls_issued_at',
                'activated_at', 'last_checked_at', 'last_error', 'requested_by',
            ]);
        });
    }
};
