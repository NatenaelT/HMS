<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Recipe extends Model
{
    use BelongsToTenant;

    protected $attributes = ['yield_qty' => 1, 'is_active' => true];

    protected $fillable = ['tenant_id', 'menu_item_id', 'yield_qty', 'is_active'];

    protected $casts = ['yield_qty' => 'integer', 'is_active' => 'boolean'];

    public function components(): HasMany
    {
        return $this->hasMany(RecipeComponent::class);
    }
}
