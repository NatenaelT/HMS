<?php

declare(strict_types=1);

namespace App\Domain\Receivables\Models;

use App\Domain\Crm\Models\Customer;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A customer (sales) invoice tracked against the AR control account. */
class ReceivableInvoice extends Model
{
    use BelongsToTenant;

    public const OPEN_STATES = ['open', 'part_paid'];

    protected $attributes = [
        'paid_minor' => 0,
        'status' => 'open',
    ];

    protected $fillable = [
        'tenant_id', 'reference', 'customer_id', 'customer_name', 'issue_date',
        'due_date', 'amount_minor', 'paid_minor', 'status', 'description',
    ];

    protected $casts = [
        'issue_date' => 'date',
        'due_date' => 'date',
        'amount_minor' => 'integer',
        'paid_minor' => 'integer',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(ReceivablePayment::class);
    }

    public function outstandingMinor(): int
    {
        return max(0, $this->amount_minor - $this->paid_minor);
    }
}
