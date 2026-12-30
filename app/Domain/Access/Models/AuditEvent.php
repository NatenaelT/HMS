<?php

declare(strict_types=1);

namespace App\Domain\Access\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use RuntimeException;

/**
 * Append-only audit record. Updates and deletes are refused in application code
 * so the trail stays tamper-evident (NFR-05, RPT-06).
 */
class AuditEvent extends Model
{
    public const UPDATED_AT = null;

    public const CREATED_AT = null;

    protected $fillable = [
        'tenant_id', 'actor_id', 'action', 'resource_type', 'resource_id',
        'scope', 'reason', 'changes', 'correlation_id', 'occurred_at',
    ];

    protected $casts = [
        'changes' => 'array',
        'occurred_at' => 'datetime',
    ];

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new RuntimeException('Audit events are append-only and cannot be updated.');
        });

        static::deleting(function (): void {
            throw new RuntimeException('Audit events are append-only and cannot be deleted.');
        });
    }
}
