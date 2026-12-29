<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Models;

use App\Domain\Access\Models\RoleAssignment;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Ties a global user to a tenant. Access is granted only through an active
 * membership; disabling a membership revokes access (ADM-02, NFR-03).
 *
 * Not tenant-scoped via the global scope because it is resolved during tenant
 * resolution itself (before a context exists).
 */
class Membership extends Model
{
    protected $fillable = ['user_id', 'tenant_id', 'status', 'display_language'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function roleAssignments(): HasMany
    {
        return $this->hasMany(RoleAssignment::class);
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }
}
