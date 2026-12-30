<?php

declare(strict_types=1);

namespace App\Domain\Treasury\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A cash/bank/mobile account in the tenant's treasury register. */
class TreasuryAccount extends Model
{
    use BelongsToTenant;

    public const TYPES = ['cash', 'bank', 'mobile'];

    protected $attributes = [
        'type' => 'cash',
        'currency' => 'ETB',
        'opening_balance_minor' => 0,
        'active' => true,
    ];

    protected $fillable = [
        'tenant_id', 'name', 'type', 'reference', 'currency', 'opening_balance_minor', 'active',
    ];

    protected $casts = [
        'opening_balance_minor' => 'integer',
        'active' => 'boolean',
    ];

    public function transactions(): HasMany
    {
        return $this->hasMany(TreasuryTransaction::class);
    }

    public function balanceMinor(): int
    {
        $in = (int) $this->transactions()->where('direction', 'in')->sum('amount_minor');
        $out = (int) $this->transactions()->where('direction', 'out')->sum('amount_minor');

        return $this->opening_balance_minor + $in - $out;
    }
}
