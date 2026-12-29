<?php

declare(strict_types=1);

namespace App\Domain\Billing\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/**
 * Signed, time-limited entitlement lease synced to a LAN edge (EDGE-05).
 * Phase 1 persists the contract; edge runtime verification is Phase 2.
 */
class EntitlementLease extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id', 'edge_site_id', 'entitlements',
        'signature', 'version', 'issued_at', 'expires_at',
    ];

    protected $casts = [
        'entitlements' => 'array',
        'version' => 'integer',
        'issued_at' => 'datetime',
        'expires_at' => 'datetime',
    ];

    public function isValidAt(\DateTimeInterface $moment): bool
    {
        return $this->expires_at->greaterThan($moment);
    }
}
