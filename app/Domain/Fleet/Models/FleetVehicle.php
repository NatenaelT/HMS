<?php

declare(strict_types=1);

namespace App\Domain\Fleet\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A fleet vehicle available for guest transport. */
class FleetVehicle extends Model
{
    use BelongsToTenant;

    public const TYPES = ['sedan', 'van', 'shuttle', 'suv', 'bus'];

    public const STATUSES = ['available', 'maintenance', 'retired'];

    protected $attributes = ['type' => 'sedan', 'capacity' => 4, 'status' => 'available'];

    protected $fillable = ['tenant_id', 'name', 'plate', 'type', 'capacity', 'status'];

    protected $casts = ['capacity' => 'integer'];

    public function trips(): HasMany
    {
        return $this->hasMany(TransportTrip::class);
    }
}
