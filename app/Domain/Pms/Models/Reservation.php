<?php

declare(strict_types=1);

namespace App\Domain\Pms\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Reservation extends Model
{
    use BelongsToTenant;

    /** Statuses that occupy inventory for availability purposes. */
    public const ACTIVE_STATES = ['hold', 'confirmed', 'checked_in'];

    protected $attributes = ['status' => 'confirmed', 'adults' => 1, 'source' => 'direct'];

    protected $fillable = [
        'tenant_id', 'property_id', 'room_type_id', 'room_id', 'guest_id',
        'confirmation_number', 'public_token', 'source', 'status', 'arrival_date', 'departure_date',
        'adults', 'rate_minor', 'tax_rate_bps', 'deposit_minor', 'rate_plan_label',
        'hold_expires_at', 'checked_in_at', 'checked_out_at', 'notes',
    ];

    protected $casts = [
        'arrival_date' => 'date',
        'departure_date' => 'date',
        'adults' => 'integer',
        'rate_minor' => 'integer',
        'tax_rate_bps' => 'integer',
        'deposit_minor' => 'integer',
        'hold_expires_at' => 'datetime',
        'checked_in_at' => 'datetime',
        'checked_out_at' => 'datetime',
    ];

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    public function roomType(): BelongsTo
    {
        return $this->belongsTo(RoomType::class);
    }

    public function guest(): BelongsTo
    {
        return $this->belongsTo(Guest::class);
    }

    public function folio(): HasOne
    {
        return $this->hasOne(Folio::class);
    }

    public function nights(): int
    {
        return (int) $this->arrival_date->diffInDays($this->departure_date);
    }

    public function isActive(): bool
    {
        return in_array($this->status, self::ACTIVE_STATES, true);
    }
}
