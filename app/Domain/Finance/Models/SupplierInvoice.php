<?php

declare(strict_types=1);

namespace App\Domain\Finance\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class SupplierInvoice extends Model
{
    use BelongsToTenant;

    protected $attributes = ['status' => 'open', 'tax_minor' => 0, 'paid_minor' => 0];

    protected $fillable = [
        'tenant_id', 'supplier_id', 'purchase_order_id', 'number', 'invoice_date',
        'due_date', 'subtotal_minor', 'tax_minor', 'total_minor', 'paid_minor', 'status', 'match_notes',
    ];

    protected $casts = [
        'invoice_date' => 'date',
        'due_date' => 'date',
        'subtotal_minor' => 'integer',
        'tax_minor' => 'integer',
        'total_minor' => 'integer',
        'paid_minor' => 'integer',
    ];

    public function outstandingMinor(): int
    {
        return max(0, $this->total_minor - $this->paid_minor);
    }
}
