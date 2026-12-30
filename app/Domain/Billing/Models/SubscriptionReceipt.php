<?php

declare(strict_types=1);

namespace App\Domain\Billing\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An immutable receipt for a verified (or authorised manual) subscription
 * payment (spec §23). Tenant-owned; one per paid invoice.
 */
class SubscriptionReceipt extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id', 'billing_invoice_id', 'payment_attempt_id', 'receipt_no',
        'amount_minor', 'currency', 'method', 'provider_reference', 'snapshot', 'issued_at',
    ];

    protected $casts = [
        'amount_minor' => 'integer',
        'snapshot' => 'array',
        'issued_at' => 'datetime',
    ];

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(BillingInvoice::class, 'billing_invoice_id');
    }
}
