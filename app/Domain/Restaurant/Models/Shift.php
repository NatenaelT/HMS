<?php

declare(strict_types=1);

namespace App\Domain\Restaurant\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Shift extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id', 'outlet_id', 'cashier_id', 'opening_float_minor',
        'expected_cash_minor', 'counted_cash_minor', 'variance_minor',
        'status', 'opened_at', 'closed_at',
    ];

    protected $casts = [
        'opening_float_minor' => 'integer',
        'expected_cash_minor' => 'integer',
        'counted_cash_minor' => 'integer',
        'variance_minor' => 'integer',
        'opened_at' => 'datetime',
        'closed_at' => 'datetime',
    ];

    public function cashMovements(): HasMany
    {
        return $this->hasMany(CashMovement::class);
    }

    public function isOpen(): bool
    {
        return $this->status === 'open';
    }
}
