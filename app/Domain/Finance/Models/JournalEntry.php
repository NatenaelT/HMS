<?php

declare(strict_types=1);

namespace App\Domain\Finance\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class JournalEntry extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id', 'source_type', 'source_id', 'description',
        'business_date', 'source_key', 'posted_at',
    ];

    protected $casts = ['business_date' => 'date', 'posted_at' => 'datetime'];

    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class);
    }

    public function balances(): bool
    {
        return (int) $this->lines()->sum('debit_minor') === (int) $this->lines()->sum('credit_minor');
    }
}
