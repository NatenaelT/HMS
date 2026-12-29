<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StockCount extends Model
{
    use BelongsToTenant;

    protected $attributes = ['status' => 'open', 'blind' => true];

    protected $fillable = [
        'tenant_id', 'stock_location_id', 'status', 'effective_date',
        'blind', 'approved_by', 'approved_at',
    ];

    protected $casts = [
        'effective_date' => 'date',
        'blind' => 'boolean',
        'approved_at' => 'datetime',
    ];

    public function lines(): HasMany
    {
        return $this->hasMany(StockCountLine::class);
    }

    public function isApproved(): bool
    {
        return $this->status === 'approved';
    }
}
