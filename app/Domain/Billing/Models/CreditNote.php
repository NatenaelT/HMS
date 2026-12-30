<?php

declare(strict_types=1);

namespace App\Domain\Billing\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A credit note against an invoice or refund (spec §26). Tenant-owned; preserved
 * for history (controlled void rather than hard delete).
 */
class CreditNote extends Model
{
    use BelongsToTenant;

    protected $table = 'subscription_credit_notes';

    public const STATUS_ISSUED = 'issued';

    public const STATUS_APPLIED = 'applied';

    public const STATUS_VOID = 'void';

    protected $fillable = [
        'tenant_id', 'billing_invoice_id', 'refund_id', 'credit_no',
        'amount_minor', 'currency', 'reason', 'status', 'issued_by',
    ];

    protected $casts = [
        'amount_minor' => 'integer',
    ];

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(BillingInvoice::class, 'billing_invoice_id');
    }
}
