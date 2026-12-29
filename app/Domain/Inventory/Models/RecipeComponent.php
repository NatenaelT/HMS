<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RecipeComponent extends Model
{
    use BelongsToTenant;

    protected $fillable = ['tenant_id', 'recipe_id', 'inventory_item_id', 'quantity_base'];

    protected $casts = ['quantity_base' => 'integer'];

    public function item(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'inventory_item_id');
    }
}
