<?php

declare(strict_types=1);

namespace App\Domain\Minibar\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A minibar consumption posting for a room/location. */
class MinibarConsumption extends Model
{
    use BelongsToTenant;

    public const OPEN_STATES = ['pending'];

    public const TERMINAL_STATES = ['charged', 'voided'];

    protected $attributes = [
        'quantity' => 1,
        'unit_price_minor' => 0,
        'total_minor' => 0,
        'status' => 'pending',
        'charge_to_folio' => true,
    ];

    protected $fillable = [
        'tenant_id', 'minibar_item_id', 'location', 'quantity', 'unit_price_minor',
        'total_minor', 'status', 'charge_to_folio', 'posted_by', 'consumed_at',
    ];

    protected $casts = [
        'quantity' => 'integer',
        'unit_price_minor' => 'integer',
        'total_minor' => 'integer',
        'charge_to_folio' => 'boolean',
        'consumed_at' => 'datetime',
    ];

    public function item(): BelongsTo
    {
        return $this->belongsTo(MinibarItem::class, 'minibar_item_id');
    }

    public function isPending(): bool
    {
        return $this->status === 'pending';
    }
}
