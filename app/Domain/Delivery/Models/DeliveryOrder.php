<?php

declare(strict_types=1);

namespace App\Domain\Delivery\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A delivery order with a received -> preparing -> out_for_delivery -> delivered lifecycle. */
class DeliveryOrder extends Model
{
    use BelongsToTenant;

    public const TERMINAL_STATES = ['delivered', 'cancelled'];

    public const TRANSITIONS = [
        'received' => ['preparing', 'cancelled'],
        'preparing' => ['out_for_delivery', 'cancelled'],
        'out_for_delivery' => ['delivered', 'cancelled'],
        'delivered' => [],
        'cancelled' => [],
    ];

    protected $attributes = ['status' => 'received', 'total_minor' => 0];

    protected $fillable = [
        'tenant_id', 'reference', 'customer_name', 'phone', 'address', 'driver_name',
        'status', 'total_minor', 'notes', 'placed_at', 'delivered_at',
    ];

    protected $casts = [
        'total_minor' => 'integer',
        'placed_at' => 'datetime',
        'delivered_at' => 'datetime',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(DeliveryOrderItem::class);
    }

    public function canTransitionTo(string $status): bool
    {
        return in_array($status, self::TRANSITIONS[$this->status] ?? [], true);
    }
}
