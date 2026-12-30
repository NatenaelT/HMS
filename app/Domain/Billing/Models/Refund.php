<?php

declare(strict_types=1);

namespace App\Domain\Billing\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A subscription refund request and its lifecycle (spec §26). Never "completed"
 * before provider confirmation or an authorised documented settlement.
 * Tenant-owned.
 */
class Refund extends Model
{
    use BelongsToTenant;

    protected $table = 'subscription_refunds';

    public const STATUS_REQUESTED = 'requested';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_REJECTED = 'rejected';

    protected $fillable = [
        'tenant_id', 'billing_invoice_id', 'amount_minor', 'currency', 'reason',
        'status', 'requested_by', 'approved_by', 'provider_reference',
        'approved_at', 'completed_at',
    ];

    protected $casts = [
        'amount_minor' => 'integer',
        'approved_at' => 'datetime',
        'completed_at' => 'datetime',
    ];

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(BillingInvoice::class, 'billing_invoice_id');
    }
}
