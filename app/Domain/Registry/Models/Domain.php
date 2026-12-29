<?php

declare(strict_types=1);

namespace App\Domain\Registry\Models;

use App\Domain\Tenancy\Models\Tenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Hostname registry. Resolved server-side during request handling; a host is a
 * routing hint only, never authorization (DOM-01/03). Not tenant-scoped: it is
 * queried by host before any tenant context exists.
 */
class Domain extends Model
{
    /** The custom-domain lifecycle, in order (DOM-02). */
    public const STATUS_REQUESTED = 'requested';

    public const STATUS_DNS_PENDING = 'dns_pending';

    public const STATUS_TLS_PENDING = 'tls_pending';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_FAILED = 'failed';

    public const STATUS_RETIRED = 'retired';

    protected $fillable = [
        'tenant_id', 'host', 'type', 'is_custom', 'status',
        'verification_token', 'dns_verified_at', 'tls_issued_at', 'activated_at',
        'last_checked_at', 'last_error', 'requested_by',
    ];

    protected $casts = [
        'is_custom' => 'boolean',
        'dns_verified_at' => 'datetime',
        'tls_issued_at' => 'datetime',
        'activated_at' => 'datetime',
        'last_checked_at' => 'datetime',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    /** A user-facing label for the current lifecycle state. */
    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_REQUESTED => 'Requested',
            self::STATUS_DNS_PENDING => 'DNS pending',
            self::STATUS_TLS_PENDING => 'TLS pending',
            self::STATUS_ACTIVE => 'Active',
            self::STATUS_FAILED => 'Failed',
            self::STATUS_RETIRED => 'Retired',
            default => ucfirst((string) $this->status),
        };
    }
}
