<?php

declare(strict_types=1);

namespace App\Domain\Commercial\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlanVersionLimit extends Model
{
    protected $fillable = ['plan_version_id', 'capacity_meter_id', 'soft_limit', 'hard_limit'];

    protected $casts = [
        'soft_limit' => 'integer',
        'hard_limit' => 'integer',
    ];

    public function planVersion(): BelongsTo
    {
        return $this->belongsTo(PlanVersion::class);
    }

    public function meter(): BelongsTo
    {
        return $this->belongsTo(CapacityMeter::class, 'capacity_meter_id');
    }
}
