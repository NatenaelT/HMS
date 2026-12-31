<?php

declare(strict_types=1);

namespace App\Domain\Delivery\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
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
        'tenant_id', 'reference', 'tracking_token', 'customer_name', 'phone', 'address', 'driver_name',
        'delivery_zone_id', 'delivery_rider_id', 'status', 'total_minor',
        'subtotal_minor', 'delivery_fee_minor', 'notes', 'placed_at', 'delivered_at',
        'proof_method', 'proof_reference', 'proved_at',
        'cod_expected_minor', 'cod_collected_minor', 'cod_reconciled_at',
    ];

    public const PROOF_METHODS = ['customer_confirmation', 'otp_code', 'signature', 'photo', 'status_confirmation'];

    protected $casts = [
        'total_minor' => 'integer',
        'subtotal_minor' => 'integer',
        'delivery_fee_minor' => 'integer',
        'cod_expected_minor' => 'integer',
        'cod_collected_minor' => 'integer',
        'placed_at' => 'datetime',
        'delivered_at' => 'datetime',
        'proved_at' => 'datetime',
        'cod_reconciled_at' => 'datetime',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(DeliveryOrderItem::class);
    }

    public function zone(): BelongsTo
    {
        return $this->belongsTo(DeliveryZone::class, 'delivery_zone_id');
    }

    public function rider(): BelongsTo
    {
        return $this->belongsTo(DeliveryRider::class, 'delivery_rider_id');
    }

    public function trackingEvents(): HasMany
    {
        return $this->hasMany(DeliveryTrackingEvent::class)->orderBy('occurred_at')->orderBy('id');
    }

    public function canTransitionTo(string $status): bool
    {
        return in_array($status, self::TRANSITIONS[$this->status] ?? [], true);
    }
}
