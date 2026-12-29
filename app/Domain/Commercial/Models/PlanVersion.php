<?php

declare(strict_types=1);

namespace App\Domain\Commercial\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PlanVersion extends Model
{
    protected $fillable = [
        'plan_id', 'version', 'currency', 'price_minor',
        'billing_period', 'trial_days', 'state', 'effective_at',
    ];

    protected $casts = [
        'price_minor' => 'integer',
        'trial_days' => 'integer',
        'effective_at' => 'datetime',
    ];

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function features(): BelongsToMany
    {
        return $this->belongsToMany(Feature::class, 'plan_version_features', 'plan_version_id', 'feature_id');
    }

    public function limits(): HasMany
    {
        return $this->hasMany(PlanVersionLimit::class);
    }

    public function hasFeature(string $key): bool
    {
        return $this->features()->where('key', $key)->exists();
    }
}
