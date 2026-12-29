<?php

declare(strict_types=1);

namespace App\Domain\Billing\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentAttempt extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'billing_invoice_id', 'tenant_id', 'tx_ref', 'amount_minor',
        'currency', 'status', 'checkout_url', 'verification', 'verified_at',
    ];

    protected $casts = [
        'verification' => 'array',
        'amount_minor' => 'integer',
        'verified_at' => 'datetime',
    ];

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(BillingInvoice::class, 'billing_invoice_id');
    }
}
