<?php

declare(strict_types=1);

namespace App\Domain\Pms\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HousekeepingTask extends Model
{
    use BelongsToTenant;

    protected $attributes = ['type' => 'cleaning', 'status' => 'pending'];

    protected $fillable = [
        'tenant_id', 'room_id', 'type', 'status', 'reservation_id', 'assigned_to', 'completed_at',
    ];

    protected $casts = ['completed_at' => 'datetime'];

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }
}
