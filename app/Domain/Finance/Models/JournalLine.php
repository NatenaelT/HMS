<?php

declare(strict_types=1);

namespace App\Domain\Finance\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JournalLine extends Model
{
    use BelongsToTenant;

    protected $attributes = ['debit_minor' => 0, 'credit_minor' => 0];

    protected $fillable = ['tenant_id', 'journal_entry_id', 'ledger_account_id', 'debit_minor', 'credit_minor'];

    protected $casts = ['debit_minor' => 'integer', 'credit_minor' => 'integer'];

    public function account(): BelongsTo
    {
        return $this->belongsTo(LedgerAccount::class, 'ledger_account_id');
    }
}
