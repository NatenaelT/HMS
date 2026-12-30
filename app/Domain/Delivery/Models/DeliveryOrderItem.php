<?php

declare(strict_types=1);

namespace App\Domain\Delivery\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A single line on a delivery order; price snapshotted on the line. */
class DeliveryOrderItem extends Model
{
    use BelongsToTenant;

    protected $attributes = ['quantity' => 1, 'unit_price_minor' => 0, 'line_total_minor' => 0];

    protected $fillable = [
        'tenant_id', 'delivery_order_id', 'menu_item_id', 'description',
        'quantity', 'unit_price_minor', 'line_total_minor',
    ];

    protected $casts = [
        'quantity' => 'integer',
        'unit_price_minor' => 'integer',
        'line_total_minor' => 'integer',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(DeliveryOrder::class, 'delivery_order_id');
    }
}
