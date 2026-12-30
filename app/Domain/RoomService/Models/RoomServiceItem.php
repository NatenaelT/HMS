<?php

declare(strict_types=1);

namespace App\Domain\RoomService\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A single line on a room-service order; price is snapshotted on the line. */
class RoomServiceItem extends Model
{
    use BelongsToTenant;

    protected $attributes = ['quantity' => 1, 'unit_price_minor' => 0, 'line_total_minor' => 0];

    protected $fillable = [
        'tenant_id', 'room_service_order_id', 'menu_item_id', 'description',
        'quantity', 'unit_price_minor', 'line_total_minor',
    ];

    protected $casts = [
        'quantity' => 'integer',
        'unit_price_minor' => 'integer',
        'line_total_minor' => 'integer',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(RoomServiceOrder::class, 'room_service_order_id');
    }
}
