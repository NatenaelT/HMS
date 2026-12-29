<?php

declare(strict_types=1);

namespace App\Domain\Commercial\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SubscriptionLimitOverride extends Model
{
    protected $fillable = [
        'subscription_id', 'capacity_meter_id', 'soft_limit', 'hard_limit',
        'effective_at', 'actor_id', 'reason',
    ];

    protected $casts = [
        'soft_limit' => 'integer',
        'hard_limit' => 'integer',
        'effective_at' => 'datetime',
    ];

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    public function meter(): BelongsTo
    {
        return $this->belongsTo(CapacityMeter::class, 'capacity_meter_id');
    }
}
