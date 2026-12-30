<?php

declare(strict_types=1);

namespace App\Domain\Receivables\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A receipt applied to a receivable invoice. */
class ReceivablePayment extends Model
{
    use BelongsToTenant;

    public const METHODS = ['cash', 'bank', 'mobile', 'card_ref'];

    protected $fillable = [
        'tenant_id', 'receivable_invoice_id', 'amount_minor', 'method', 'reference', 'received_on',
    ];

    protected $casts = [
        'amount_minor' => 'integer',
        'received_on' => 'date',
    ];

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(ReceivableInvoice::class, 'receivable_invoice_id');
    }
}
