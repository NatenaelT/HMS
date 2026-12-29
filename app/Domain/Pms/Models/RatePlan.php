<?php

declare(strict_types=1);

namespace App\Domain\Pms\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class RatePlan extends Model
{
    use BelongsToTenant;

    protected $attributes = ['is_active' => true, 'min_stay' => 1, 'priority' => 0];

    protected $fillable = [
        'tenant_id', 'room_type_id', 'name', 'rate_minor',
        'start_date', 'end_date', 'min_stay', 'priority', 'is_active',
    ];

    protected $casts = [
        'rate_minor' => 'integer',
        'start_date' => 'date',
        'end_date' => 'date',
        'min_stay' => 'integer',
        'priority' => 'integer',
        'is_active' => 'boolean',
    ];
}
