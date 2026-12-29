<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Models;

use App\Domain\Commercial\Models\Subscription;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Tenant extends Model
{
    use HasFactory;

    protected $fillable = [
        'slug', 'name', 'legal_name', 'timezone', 'currency',
        'default_locale', 'enabled_locales', 'brand', 'status',
    ];

    protected $casts = [
        'enabled_locales' => 'array',
        'brand' => 'array',
    ];

    public function properties(): HasMany
    {
        return $this->hasMany(Property::class);
    }

    public function outlets(): HasMany
    {
        return $this->hasMany(Outlet::class);
    }

    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class);
    }

    public function subscription(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }
}
