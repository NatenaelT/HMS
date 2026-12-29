<?php

declare(strict_types=1);

namespace App\Domain\Pms\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Room extends Model
{
    use BelongsToTenant;

    protected $attributes = ['status' => 'vacant', 'housekeeping_status' => 'clean'];

    protected $fillable = [
        'tenant_id', 'property_id', 'room_type_id', 'number', 'floor',
        'status', 'housekeeping_status',
    ];

    public function roomType(): BelongsTo
    {
        return $this->belongsTo(RoomType::class);
    }

    public function isReadyForArrival(): bool
    {
        return in_array($this->housekeeping_status, ['clean', 'inspected'], true);
    }

    public function isVacant(): bool
    {
        return $this->status === 'vacant';
    }
}
