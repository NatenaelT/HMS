<?php

declare(strict_types=1);

namespace App\Domain\Restaurant\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A configurable floor / seating area within a restaurant outlet (spec §4):
 * dining hall, terrace, VIP room, private dining, bar seating, outdoor, food
 * court. Tenant-owned; tables belong to an area.
 */
class DiningArea extends Model
{
    use BelongsToTenant;

    public const TYPES = ['dining_hall', 'terrace', 'vip', 'private', 'bar', 'outdoor', 'food_court'];

    protected $fillable = ['tenant_id', 'outlet_id', 'name', 'type', 'display_order', 'is_active'];

    protected $casts = [
        'display_order' => 'integer',
        'is_active' => 'boolean',
    ];

    public function tables(): HasMany
    {
        return $this->hasMany(DiningTable::class);
    }
}
