<?php

declare(strict_types=1);

namespace App\Domain\Fleet\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A guest transport trip assigned to a vehicle. */
class TransportTrip extends Model
{
    use BelongsToTenant;

    public const TRANSITIONS = [
        'scheduled' => ['dispatched', 'cancelled'],
        'dispatched' => ['completed', 'cancelled'],
        'completed' => [],
        'cancelled' => [],
    ];

    protected $attributes = ['status' => 'scheduled', 'passengers' => 1];

    protected $fillable = [
        'tenant_id', 'fleet_vehicle_id', 'guest_name', 'pickup', 'dropoff',
        'scheduled_for', 'passengers', 'status', 'notes',
    ];

    protected $casts = ['scheduled_for' => 'datetime', 'passengers' => 'integer'];

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(FleetVehicle::class, 'fleet_vehicle_id');
    }

    public function canTransitionTo(string $status): bool
    {
        return in_array($status, self::TRANSITIONS[$this->status] ?? [], true);
    }
}
