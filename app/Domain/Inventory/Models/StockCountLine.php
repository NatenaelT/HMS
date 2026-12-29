<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class StockCountLine extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id', 'stock_count_id', 'inventory_item_id',
        'counted_qty_base', 'system_qty_base', 'variance_qty_base',
    ];

    protected $casts = [
        'counted_qty_base' => 'integer',
        'system_qty_base' => 'integer',
        'variance_qty_base' => 'integer',
    ];
}
