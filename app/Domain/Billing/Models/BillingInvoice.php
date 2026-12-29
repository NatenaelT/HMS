<?php

declare(strict_types=1);

namespace App\Domain\Billing\Models;

use App\Domain\Commercial\Models\PlanVersion;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BillingInvoice extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id', 'plan_version_id', 'invoice_no',
        'amount_minor', 'currency', 'status', 'snapshot', 'paid_at',
    ];

    protected $casts = [
        'snapshot' => 'array',
        'amount_minor' => 'integer',
        'paid_at' => 'datetime',
    ];

    public function planVersion(): BelongsTo
    {
        return $this->belongsTo(PlanVersion::class);
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(PaymentAttempt::class);
    }

    public function isPaid(): bool
    {
        return $this->status === 'paid';
    }
}
