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
    protected $fillable = ['tenant_id', 'host', 'type', 'status'];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }
}
