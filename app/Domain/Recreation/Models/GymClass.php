<?php

declare(strict_types=1);

namespace App\Domain\Recreation\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A scheduled recreation class with a seat capacity. */
class GymClass extends Model
{
    use BelongsToTenant;

    protected $attributes = ['duration_minutes' => 60, 'capacity' => 10, 'active' => true];

    protected $fillable = ['tenant_id', 'name', 'instructor', 'scheduled_for', 'duration_minutes', 'capacity', 'active'];

    protected $casts = [
        'scheduled_for' => 'datetime',
        'duration_minutes' => 'integer',
        'capacity' => 'integer',
        'active' => 'boolean',
    ];

    public function bookings(): HasMany
    {
        return $this->hasMany(GymBooking::class);
    }

    public function activeBookingsCount(): int
    {
        return (int) $this->bookings()->whereIn('status', ['booked', 'attended'])->count();
    }

    public function seatsLeft(): int
    {
        return max(0, $this->capacity - $this->activeBookingsCount());
    }
}
