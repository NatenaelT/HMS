<?php

declare(strict_types=1);

namespace App\Domain\Budget\Models;

use App\Domain\Finance\Models\LedgerAccount;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A single budgeted amount for one ledger account within a budget. */
class BudgetLine extends Model
{
    use BelongsToTenant;

    protected $attributes = ['budgeted_minor' => 0];

    protected $fillable = [
        'tenant_id', 'budget_id', 'ledger_account_id', 'budgeted_minor',
    ];

    protected $casts = ['budgeted_minor' => 'integer'];

    public function budget(): BelongsTo
    {
        return $this->belongsTo(Budget::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(LedgerAccount::class, 'ledger_account_id');
    }
}
