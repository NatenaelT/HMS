<?php

declare(strict_types=1);

namespace App\Domain\Budget\Models;

use App\Domain\Finance\Models\AccountingPeriod;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A budget for one accounting period, holding a line per ledger account. */
class Budget extends Model
{
    use BelongsToTenant;

    public const STATUSES = ['draft', 'active', 'closed'];

    protected $attributes = ['status' => 'draft'];

    protected $fillable = [
        'tenant_id', 'accounting_period_id', 'name', 'status', 'notes',
    ];

    public function period(): BelongsTo
    {
        return $this->belongsTo(AccountingPeriod::class, 'accounting_period_id');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(BudgetLine::class);
    }

    public function totalBudgetedMinor(): int
    {
        return (int) $this->lines()->sum('budgeted_minor');
    }
}
