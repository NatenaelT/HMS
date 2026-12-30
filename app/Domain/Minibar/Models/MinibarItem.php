<?php

declare(strict_types=1);

namespace App\Domain\Minibar\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A priced minibar catalogue item. */
class MinibarItem extends Model
{
    use BelongsToTenant;

    public const CATEGORIES = ['beverage', 'snack', 'spirit', 'other'];

    protected $attributes = [
        'category' => 'beverage',
        'price_minor' => 0,
        'par_level' => 0,
        'active' => true,
    ];

    protected $fillable = [
        'tenant_id', 'name', 'sku', 'category', 'price_minor', 'par_level', 'active',
    ];

    protected $casts = [
        'price_minor' => 'integer',
        'par_level' => 'integer',
        'active' => 'boolean',
    ];

    public function consumptions(): HasMany
    {
        return $this->hasMany(MinibarConsumption::class);
    }
}
