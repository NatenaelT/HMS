<?php

declare(strict_types=1);

namespace App\Domain\Delivery\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/**
 * A delivery rider / driver (spec §36). Replaces the free-text driver name with
 * a managed entity carrying contact, vehicle, availability and account status.
 */
class DeliveryRider extends Model
{
    use BelongsToTenant;

    public const STATUSES = ['active', 'inactive', 'suspended'];

    protected $fillable = [
        'tenant_id', 'outlet_id', 'name', 'phone', 'vehicle_type', 'vehicle_reg', 'status', 'is_available',
    ];

    protected $casts = ['is_available' => 'boolean'];

    public function isAssignable(): bool
    {
        return $this->status === 'active' && $this->is_available;
    }
}
