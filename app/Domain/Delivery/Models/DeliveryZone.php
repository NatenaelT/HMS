<?php

declare(strict_types=1);

namespace App\Domain\Delivery\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/**
 * A configurable delivery zone (spec §33): flat fee, minimum order, optional
 * free-delivery threshold and ETA. Fees are computed from the zone on the
 * server; nothing about the fee is trusted from the client.
 */
class DeliveryZone extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id', 'outlet_id', 'name', 'flat_fee_minor', 'min_order_minor',
        'free_threshold_minor', 'eta_minutes', 'is_active',
    ];

    protected $casts = [
        'flat_fee_minor' => 'integer',
        'min_order_minor' => 'integer',
        'free_threshold_minor' => 'integer',
        'eta_minutes' => 'integer',
        'is_active' => 'boolean',
    ];

    /** Server-side fee for a given subtotal: free past the threshold, else the flat fee. */
    public function feeFor(int $subtotalMinor): int
    {
        if ($this->free_threshold_minor !== null && $subtotalMinor >= (int) $this->free_threshold_minor) {
            return 0;
        }

        return (int) $this->flat_fee_minor;
    }
}
