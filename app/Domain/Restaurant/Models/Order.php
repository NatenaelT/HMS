<?php

declare(strict_types=1);

namespace App\Domain\Restaurant\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id', 'outlet_id', 'dining_table_id', 'shift_id', 'number', 'type',
        'status', 'covers', 'subtotal_minor', 'discount_minor', 'tax_minor',
        'total_minor', 'paid_minor', 'opened_by', 'paid_at', 'held_at', 'requires_approval',
    ];

    protected $casts = [
        'covers' => 'integer',
        'subtotal_minor' => 'integer',
        'discount_minor' => 'integer',
        'tax_minor' => 'integer',
        'total_minor' => 'integer',
        'paid_minor' => 'integer',
        'paid_at' => 'datetime',
        'held_at' => 'datetime',
        'requires_approval' => 'boolean',
    ];

    public function lines(): HasMany
    {
        return $this->hasMany(OrderLine::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(KitchenTicket::class);
    }

    public function activeLines(): HasMany
    {
        return $this->lines()->where('status', '!=', 'void');
    }

    public function balanceMinor(): int
    {
        return max(0, $this->total_minor - $this->paid_minor);
    }

    public function isPaid(): bool
    {
        return in_array($this->status, ['paid', 'closed'], true);
    }

    public function isHeld(): bool
    {
        return $this->held_at !== null;
    }
}
