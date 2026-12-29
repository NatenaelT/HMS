<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class InventoryItem extends Model
{
    use BelongsToTenant;

    protected $attributes = [
        'purchase_to_base_factor' => 1,
        'cost_method' => 'average',
        'min_qty_base' => 0,
        'allow_negative' => false,
        'is_active' => true,
        'last_cost_minor' => 0,
    ];

    protected $fillable = [
        'tenant_id', 'outlet_id', 'name', 'sku', 'category', 'base_unit',
        'purchase_unit', 'purchase_to_base_factor', 'last_cost_minor', 'cost_method',
        'min_qty_base', 'max_qty_base', 'allow_negative', 'is_active',
    ];

    protected $casts = [
        'purchase_to_base_factor' => 'integer',
        'last_cost_minor' => 'integer',
        'min_qty_base' => 'integer',
        'max_qty_base' => 'integer',
        'allow_negative' => 'boolean',
        'is_active' => 'boolean',
    ];
}
