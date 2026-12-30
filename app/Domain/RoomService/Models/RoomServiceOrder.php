<?php

declare(strict_types=1);

namespace App\Domain\RoomService\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** An in-room dining order: received -> preparing -> delivered (or cancelled). */
class RoomServiceOrder extends Model
{
    use BelongsToTenant;

    public const OPEN_STATES = ['received', 'preparing'];

    public const TERMINAL_STATES = ['delivered', 'cancelled'];

    public const TRANSITIONS = [
        'received' => ['preparing', 'cancelled'],
        'preparing' => ['delivered', 'cancelled'],
        'delivered' => [],
        'cancelled' => [],
    ];

    protected $attributes = [
        'status' => 'received',
        'charge_to_folio' => true,
        'total_minor' => 0,
    ];

    protected $fillable = [
        'tenant_id', 'reference', 'room_number', 'guest_name', 'status',
        'charge_to_folio', 'total_minor', 'notes', 'received_at', 'delivered_at',
    ];

    protected $casts = [
        'charge_to_folio' => 'boolean',
        'total_minor' => 'integer',
        'received_at' => 'datetime',
        'delivered_at' => 'datetime',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(RoomServiceItem::class);
    }

    public function canTransitionTo(string $status): bool
    {
        return in_array($status, self::TRANSITIONS[$this->status] ?? [], true);
    }
}
