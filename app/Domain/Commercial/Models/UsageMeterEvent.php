<?php

declare(strict_types=1);

namespace App\Domain\Commercial\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class UsageMeterEvent extends Model
{
    use BelongsToTenant;

    protected $fillable = ['tenant_id', 'capacity_meter_id', 'source_key', 'quantity', 'occurred_at'];

    protected $casts = [
        'quantity' => 'integer',
        'occurred_at' => 'datetime',
    ];
}
