<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Outlet extends Model
{
    use BelongsToTenant;

    protected $fillable = ['tenant_id', 'property_id', 'name', 'type', 'status', 'menu_token'];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    public function stations(): HasMany
    {
        return $this->hasMany(Station::class);
    }
}
