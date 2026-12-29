<?php

declare(strict_types=1);

namespace App\Domain\Pms\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RoomType extends Model
{
    use BelongsToTenant;

    protected $attributes = ['is_active' => true, 'default_occupancy' => 2, 'max_occupancy' => 2];

    protected $fillable = [
        'tenant_id', 'property_id', 'name', 'code', 'base_rate_minor',
        'default_occupancy', 'max_occupancy', 'is_active',
    ];

    protected $casts = [
        'base_rate_minor' => 'integer',
        'default_occupancy' => 'integer',
        'max_occupancy' => 'integer',
        'is_active' => 'boolean',
    ];

    public function rooms(): HasMany
    {
        return $this->hasMany(Room::class);
    }

    public function ratePlans(): HasMany
    {
        return $this->hasMany(RatePlan::class);
    }
}
