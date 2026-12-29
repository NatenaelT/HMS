<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class StockMovement extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id', 'inventory_item_id', 'stock_location_id', 'type',
        'quantity_base', 'unit_cost_minor', 'reference', 'source_key', 'actor_id', 'occurred_at',
    ];

    protected $casts = [
        'quantity_base' => 'integer',
        'unit_cost_minor' => 'integer',
        'occurred_at' => 'datetime',
    ];
}
