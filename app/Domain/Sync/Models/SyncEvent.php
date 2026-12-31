<?php

declare(strict_types=1);

namespace App\Domain\Sync\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A durable local event pushed from an edge device into the cloud inbox
 * (spec §49). Ingestion is idempotent on (tenant_id, event_uid): a replayed
 * event is marked 'duplicate' and never reprocessed, so a WAN interruption and
 * retry can never create duplicate sales, payments or stock movements.
 */
class SyncEvent extends Model
{
    use BelongsToTenant;

    public const STATUSES = ['accepted', 'duplicate', 'quarantined'];

    protected $fillable = [
        'tenant_id', 'pos_device_id', 'event_uid', 'local_seq',
        'type', 'payload', 'status', 'note', 'occurred_at', 'received_at',
    ];

    protected $casts = [
        'payload' => 'array',
        'local_seq' => 'integer',
        'occurred_at' => 'datetime',
        'received_at' => 'datetime',
    ];

    public function device(): BelongsTo
    {
        return $this->belongsTo(PosDevice::class, 'pos_device_id');
    }
}
