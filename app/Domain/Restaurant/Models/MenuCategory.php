<?php

declare(strict_types=1);

namespace App\Domain\Restaurant\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MenuCategory extends Model
{
    use BelongsToTenant;

    public const MENU_TYPES = [
        'all', 'breakfast', 'lunch', 'dinner', 'beverage', 'bar', 'seasonal',
        'event', 'room_service', 'delivery', 'takeaway', 'promo',
    ];

    protected $fillable = ['tenant_id', 'outlet_id', 'parent_id', 'name', 'name_am', 'menu_type', 'sort', 'is_active'];

    protected $casts = ['is_active' => 'boolean', 'sort' => 'integer'];

    public function items(): HasMany
    {
        return $this->hasMany(MenuItem::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }
}
