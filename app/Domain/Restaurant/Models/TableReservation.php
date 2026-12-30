<?php

declare(strict_types=1);

namespace App\Domain\Restaurant\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/** A timed table booking with a booked -> seated -> completed lifecycle. */
class TableReservation extends Model
{
    use BelongsToTenant;

    public const STATUSES = ['booked', 'seated', 'completed', 'cancelled', 'no_show'];

    /** Statuses that still occupy the table's time slot. */
    public const ACTIVE = ['booked', 'seated'];

    protected $attributes = ['status' => 'booked', 'duration_minutes' => 90];

    protected $fillable = [
        'tenant_id', 'dining_table_id', 'guest_name', 'guest_phone', 'party_size',
        'reserved_for', 'duration_minutes', 'status', 'notes',
    ];

    protected $casts = [
        'reserved_for' => 'datetime',
        'party_size' => 'integer',
        'duration_minutes' => 'integer',
    ];

    public function table(): BelongsTo
    {
        return $this->belongsTo(DiningTable::class, 'dining_table_id');
    }

    public function endsAt(): Carbon
    {
        return $this->reserved_for->copy()->addMinutes($this->duration_minutes);
    }
}
