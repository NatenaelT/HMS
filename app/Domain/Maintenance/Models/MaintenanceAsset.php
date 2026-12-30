<?php

declare(strict_types=1);

namespace App\Domain\Maintenance\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A maintainable asset (equipment, room, vehicle, system) in the tenant's
 * engineering register. Optionally carries a preventive-service interval that
 * drives automatic work-order generation.
 */
class MaintenanceAsset extends Model
{
    use BelongsToTenant;

    public const STATUSES = ['operational', 'needs_attention', 'out_of_service', 'retired'];

    protected $attributes = [
        'category' => 'equipment',
        'status' => 'operational',
    ];

    protected $fillable = [
        'tenant_id', 'name', 'code', 'category', 'location', 'status',
        'service_interval_days', 'last_serviced_on', 'next_service_on', 'notes',
    ];

    protected $casts = [
        'service_interval_days' => 'integer',
        'last_serviced_on' => 'date',
        'next_service_on' => 'date',
    ];

    public function workOrders(): HasMany
    {
        return $this->hasMany(WorkOrder::class, 'asset_id');
    }

    public function hasPreventiveSchedule(): bool
    {
        return $this->service_interval_days !== null && $this->service_interval_days > 0;
    }
}
