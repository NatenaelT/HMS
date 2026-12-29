<?php

declare(strict_types=1);

namespace App\Domain\Restaurant\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MenuItem extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id', 'menu_category_id', 'name', 'sku',
        'base_price_minor', 'tax_class', 'is_available',
    ];

    protected $attributes = ['is_available' => true, 'tax_class' => 'standard'];

    protected $casts = ['base_price_minor' => 'integer', 'is_available' => 'boolean'];

    public function category(): BelongsTo
    {
        return $this->belongsTo(MenuCategory::class, 'menu_category_id');
    }

    public function variants(): HasMany
    {
        return $this->hasMany(MenuItemVariant::class);
    }
}
