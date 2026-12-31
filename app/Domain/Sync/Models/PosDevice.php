<?php

declare(strict_types=1);

namespace App\Domain\Sync\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An enrolled point-of-sale / edge device (spec §47–51, cloud side).
 *
 * The cloud holds the device registry and issues signed, time-limited
 * entitlement leases. The on-premise edge binary that would run on the device
 * itself, and physical-hardware acceptance, are a separate device-dependent
 * effort and are NOT represented as implemented here.
 */
class PosDevice extends Model
{
    use BelongsToTenant;

    public const TYPES = ['pos', 'kds', 'bar', 'waiter', 'printer', 'kiosk'];

    public const STATUSES = ['active', 'revoked'];

    /** Connection/sync states surfaced to operators (spec §49). */
    public const SYNC_STATES = [
        'online',          // connected to cloud
        'local_connected', // on LAN, cloud unreachable, serving from edge
        'offline',         // no connectivity
        'synchronizing',   // flushing queued local events
        'sync_failed',     // last sync attempt failed
        'action_required', // operator intervention needed (e.g. lease expired)
    ];

    protected $fillable = [
        'tenant_id', 'outlet_id', 'name', 'type', 'device_uid',
        'enrollment_token', 'status', 'sync_state', 'last_seen_at',
    ];

    protected $casts = ['last_seen_at' => 'datetime'];

    protected $hidden = ['enrollment_token'];

    public function syncEvents(): HasMany
    {
        return $this->hasMany(SyncEvent::class);
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }
}
