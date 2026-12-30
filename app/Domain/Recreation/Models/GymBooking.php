<?php

declare(strict_types=1);

namespace App\Domain\Recreation\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A member's booking for a recreation class. */
class GymBooking extends Model
{
    use BelongsToTenant;

    public const STATUSES = ['booked', 'attended', 'cancelled'];

    protected $attributes = ['status' => 'booked'];

    protected $fillable = ['tenant_id', 'gym_class_id', 'member_name', 'status'];

    public function gymClass(): BelongsTo
    {
        return $this->belongsTo(GymClass::class, 'gym_class_id');
    }
}
