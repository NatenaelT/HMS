<?php

declare(strict_types=1);

namespace App\Domain\Tax\Models;

use App\Domain\Finance\Models\AccountingPeriod;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A period tax return with a draft -> filed -> paid lifecycle. */
class TaxFiling extends Model
{
    use BelongsToTenant;

    public const STATUSES = ['draft', 'filed', 'paid'];

    protected $attributes = ['status' => 'draft', 'taxable_base_minor' => 0, 'tax_due_minor' => 0];

    protected $fillable = [
        'tenant_id', 'accounting_period_id', 'kind', 'taxable_base_minor',
        'tax_due_minor', 'status', 'reference', 'filed_on', 'paid_on',
    ];

    protected $casts = [
        'taxable_base_minor' => 'integer',
        'tax_due_minor' => 'integer',
        'filed_on' => 'date',
        'paid_on' => 'date',
    ];

    public function period(): BelongsTo
    {
        return $this->belongsTo(AccountingPeriod::class, 'accounting_period_id');
    }
}
