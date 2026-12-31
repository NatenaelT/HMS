<?php

declare(strict_types=1);

namespace App\Domain\Restaurant\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class KitchenTicket extends Model
{
    use BelongsToTenant;

    protected $fillable = ['tenant_id', 'order_id', 'station_id', 'kind', 'note', 'status', 'routed_at', 'ready_at'];

    protected $casts = ['routed_at' => 'datetime', 'ready_at' => 'datetime'];

    public const FLOW = ['new', 'accepted', 'preparing', 'ready', 'served'];

    public const KINDS = ['order', 'amendment'];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(KitchenTicketLine::class);
    }
}
