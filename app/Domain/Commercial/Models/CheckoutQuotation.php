<?php

declare(strict_types=1);

namespace App\Domain\Commercial\Models;

use App\Domain\Billing\Models\BillingInvoice;
use App\Domain\Tenancy\Models\Tenant;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An immutable, server-computed subscription quotation snapshot (spec §6/§9).
 * Tenant-owned and fail-closed scoped. Once created the monetary columns are the
 * source of truth for the invoice and payment reconciliation.
 */
class CheckoutQuotation extends Model
{
    use BelongsToTenant;

    public const STATUS_QUOTED = 'quoted';

    public const STATUS_CONVERTED = 'converted';

    public const STATUS_EXPIRED = 'expired';

    protected $fillable = [
        'tenant_id', 'plan_version_id', 'reference', 'billing_cycle', 'currency',
        'package_amount_minor', 'addons_amount_minor', 'setup_fee_minor',
        'discount_minor', 'tax_minor', 'total_minor', 'snapshot', 'status',
        'created_by', 'billing_invoice_id',
    ];

    protected $casts = [
        'package_amount_minor' => 'integer',
        'addons_amount_minor' => 'integer',
        'setup_fee_minor' => 'integer',
        'discount_minor' => 'integer',
        'tax_minor' => 'integer',
        'total_minor' => 'integer',
        'snapshot' => 'array',
    ];

    public function planVersion(): BelongsTo
    {
        return $this->belongsTo(PlanVersion::class);
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(BillingInvoice::class, 'billing_invoice_id');
    }
}
