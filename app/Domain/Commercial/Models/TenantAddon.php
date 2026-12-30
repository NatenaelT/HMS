<?php

declare(strict_types=1);

namespace App\Domain\Commercial\Models;

use App\Domain\Billing\Models\BillingInvoice;
use App\Domain\Tenancy\Models\Tenant;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A tenant's purchased add-on (spec §21). Entitlement is live only while the
 * row is in the `active` state; pending/canceled/expired grant nothing. Keys
 * and price are snapshots, independent of later catalogue edits.
 */
class TenantAddon extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id', 'addon_id', 'subscription_id', 'billing_invoice_id',
        'state', 'quantity', 'unit_price_minor', 'currency', 'billing_frequency',
        'feature_key', 'capacity_meter_key',
        'activated_at', 'current_period_end', 'canceled_at', 'cancel_reason',
    ];

    protected $casts = [
        'quantity' => 'integer',
        'unit_price_minor' => 'integer',
        'activated_at' => 'datetime',
        'current_period_end' => 'datetime',
        'canceled_at' => 'datetime',
    ];

    /** States in which the add-on's entitlement is live. */
    public const ACTIVE_STATES = ['active'];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function addon(): BelongsTo
    {
        return $this->belongsTo(Addon::class);
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(BillingInvoice::class, 'billing_invoice_id');
    }

    public function isActive(): bool
    {
        return in_array($this->state, self::ACTIVE_STATES, true);
    }

    public function totalPriceMinor(): int
    {
        return $this->unit_price_minor * $this->quantity;
    }
}
