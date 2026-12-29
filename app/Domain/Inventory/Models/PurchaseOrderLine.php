<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PurchaseOrderLine extends Model
{
    use BelongsToTenant;

    protected $attributes = ['received_qty_base' => 0, 'unit_cost_minor' => 0];

    protected $fillable = [
        'tenant_id', 'purchase_order_id', 'inventory_item_id',
        'ordered_qty_base', 'received_qty_base', 'unit_cost_minor',
    ];

    protected $casts = [
        'ordered_qty_base' => 'integer',
        'received_qty_base' => 'integer',
        'unit_cost_minor' => 'integer',
    ];

    public function item(): BelongsTo
    {
        return $this->belongsTo(InventoryItem::class, 'inventory_item_id');
    }

    public function remainingBase(): int
    {
        return max(0, $this->ordered_qty_base - $this->received_qty_base);
    }
}
