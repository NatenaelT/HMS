<?php

declare(strict_types=1);

namespace App\Domain\Laundry\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A line on a laundry order: a garment/linen type, a service and a quantity. */
class LaundryOrderItem extends Model
{
    use BelongsToTenant;

    public const SERVICES = ['wash', 'dry_clean', 'press', 'iron'];

    protected $attributes = [
        'service' => 'wash',
        'quantity' => 1,
        'unit_price_minor' => 0,
        'line_total_minor' => 0,
    ];

    protected $fillable = [
        'tenant_id', 'laundry_order_id', 'description', 'service',
        'quantity', 'unit_price_minor', 'line_total_minor',
    ];

    protected $casts = [
        'quantity' => 'integer',
        'unit_price_minor' => 'integer',
        'line_total_minor' => 'integer',
    ];

    public function order(): BelongsTo
    {
        return $this->belongsTo(LaundryOrder::class, 'laundry_order_id');
    }
}
