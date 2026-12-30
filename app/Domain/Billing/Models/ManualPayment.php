<?php

declare(strict_types=1);

namespace App\Domain\Billing\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An authorised non-Chapa payment (e.g. bank transfer), with entry/approval
 * separation (spec §25). Tenant-owned.
 */
class ManualPayment extends Model
{
    use BelongsToTenant;

    public const STATUS_RECORDED = 'recorded';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    protected $fillable = [
        'tenant_id', 'billing_invoice_id', 'amount_minor', 'currency', 'method',
        'reference', 'evidence_note', 'paid_on', 'status', 'recorded_by',
        'approved_by', 'approved_at',
    ];

    protected $casts = [
        'amount_minor' => 'integer',
        'paid_on' => 'date',
        'approved_at' => 'datetime',
    ];

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(BillingInvoice::class, 'billing_invoice_id');
    }
}
