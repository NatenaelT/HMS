<?php

declare(strict_types=1);

namespace App\Domain\Access\Models;

use App\Domain\Tenancy\Models\Membership;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RoleAssignment extends Model
{
    protected $fillable = ['membership_id', 'role_id', 'scope_type', 'scope_id'];

    public function membership(): BelongsTo
    {
        return $this->belongsTo(Membership::class);
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }
}
