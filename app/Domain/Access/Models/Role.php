<?php

declare(strict_types=1);

namespace App\Domain\Access\Models;

use App\Domain\Tenancy\Models\Tenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A role is either a platform/system role (tenant_id null) or a tenant role.
 * System roles are not editable; tenants may create custom roles within the
 * permissions they are granted (SRS §3, ADM-02).
 */
class Role extends Model
{
    protected $fillable = ['tenant_id', 'key', 'name', 'is_system', 'scope_level'];

    protected $casts = ['is_system' => 'boolean'];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function permissions(): BelongsToMany
    {
        return $this->belongsToMany(Permission::class);
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(RoleAssignment::class);
    }

    public function isPlatformRole(): bool
    {
        return $this->tenant_id === null;
    }
}
