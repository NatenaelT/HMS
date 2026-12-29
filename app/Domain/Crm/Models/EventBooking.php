<?php

declare(strict_types=1);

namespace App\Domain\Crm\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EventBooking extends Model
{
    use BelongsToTenant;

    /** Statuses that hold the venue for conflict checks. */
    public const ACTIVE_STATES = ['hold', 'confirmed'];

    protected $attributes = ['status' => 'confirmed', 'guest_count' => 0, 'quote_minor' => 0, 'deposit_minor' => 0];

    protected $fillable = [
        'tenant_id', 'venue_id', 'customer_id', 'title', 'start_at', 'end_at',
        'guest_count', 'package', 'quote_minor', 'deposit_minor', 'status',
    ];

    protected $casts = [
        'start_at' => 'datetime',
        'end_at' => 'datetime',
        'guest_count' => 'integer',
        'quote_minor' => 'integer',
        'deposit_minor' => 'integer',
    ];

    public function venue(): BelongsTo
    {
        return $this->belongsTo(Venue::class);
    }
}
