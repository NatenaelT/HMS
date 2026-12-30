<?php

declare(strict_types=1);

namespace App\Domain\Laundry\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A laundry/valet order. Moves through received → processing → ready →
 * delivered, with cancel available until delivery.
 */
class LaundryOrder extends Model
{
    use BelongsToTenant;

    public const TYPES = ['guest', 'house'];

    public const OPEN_STATES = ['received', 'processing', 'ready'];

    public const TERMINAL_STATES = ['delivered', 'cancelled'];

    public const TRANSITIONS = [
        'received' => ['processing', 'cancelled'],
        'processing' => ['ready', 'cancelled'],
        'ready' => ['delivered', 'cancelled'],
        'delivered' => [],
        'cancelled' => [],
    ];

    protected $attributes = [
        'type' => 'guest',
        'status' => 'received',
        'express' => false,
        'charge_to_folio' => false,
        'total_minor' => 0,
    ];

    protected $fillable = [
        'tenant_id', 'reference', 'type', 'customer_name', 'location', 'status',
        'express', 'charge_to_folio', 'total_minor', 'notes',
        'received_at', 'promised_at', 'delivered_at',
    ];

    protected $casts = [
        'express' => 'boolean',
        'charge_to_folio' => 'boolean',
        'total_minor' => 'integer',
        'received_at' => 'datetime',
        'promised_at' => 'datetime',
        'delivered_at' => 'datetime',
    ];

    public function items(): HasMany
    {
        return $this->hasMany(LaundryOrderItem::class);
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN_STATES, true);
    }

    public function canTransitionTo(string $status): bool
    {
        return in_array($status, self::TRANSITIONS[$this->status] ?? [], true);
    }
}
