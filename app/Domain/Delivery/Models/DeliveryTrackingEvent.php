<?php

declare(strict_types=1);

namespace App\Domain\Delivery\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/**
 * A timestamped delivery status event (spec §34/§38) forming the customer-facing
 * tracking history.
 */
class DeliveryTrackingEvent extends Model
{
    use BelongsToTenant;

    protected $fillable = ['tenant_id', 'delivery_order_id', 'status', 'note', 'occurred_at'];

    protected $casts = ['occurred_at' => 'datetime'];
}
