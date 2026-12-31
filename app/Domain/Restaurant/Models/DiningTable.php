<?php

declare(strict_types=1);

namespace App\Domain\Restaurant\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DiningTable extends Model
{
    use BelongsToTenant;

    /**
     * Full occupancy-status lifecycle (spec §4). `available` and `seated` remain
     * valid for backward compatibility with earlier POS data; `seated` is
     * treated as equivalent to `occupied` by the service layer.
     */
    public const STATUSES = [
        'available', 'reserved', 'occupied', 'order_placed', 'preparing',
        'served', 'bill_requested', 'payment_pending', 'cleaning', 'unavailable',
    ];

    protected $fillable = [
        'tenant_id', 'outlet_id', 'dining_area_id', 'name', 'code', 'section',
        'seats', 'assigned_waiter_id', 'status', 'qr_token', 'reservable', 'is_active',
    ];

    protected $casts = [
        'seats' => 'integer',
        'reservable' => 'boolean',
        'is_active' => 'boolean',
    ];

    public function area(): BelongsTo
    {
        return $this->belongsTo(DiningArea::class, 'dining_area_id');
    }

    public function reservations(): HasMany
    {
        return $this->hasMany(TableReservation::class);
    }

    /** Orders currently open on this table (not closed/void). */
    public function openOrders(): HasMany
    {
        return $this->hasMany(Order::class)->whereNotIn('status', ['closed', 'void']);
    }

    public function isOccupied(): bool
    {
        return ! in_array($this->status, ['available', 'cleaning', 'unavailable'], true);
    }
}
