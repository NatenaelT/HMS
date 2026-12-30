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
        'quarterly_price_minor', 'annual_price_minor', 'setup_fee_minor',
        'billing_period', 'trial_days', 'grace_days', 'premium_support',
        'state', 'effective_at',
    ];

    protected $casts = [
        'price_minor' => 'integer',
        'quarterly_price_minor' => 'integer',
        'annual_price_minor' => 'integer',
        'setup_fee_minor' => 'integer',
        'trial_days' => 'integer',
        'grace_days' => 'integer',
        'premium_support' => 'boolean',
        'effective_at' => 'datetime',
    ];

    public function isDraft(): bool
    {
        return $this->state === 'draft';
    }

    /** Included (non-optional) module features. */
    public function includedFeatures(): BelongsToMany
    {
        return $this->features()->wherePivot('is_optional', false);
    }

    /** Optional add-on module features. */
    public function optionalFeatures(): BelongsToMany
    {
        return $this->features()->wherePivot('is_optional', true);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function features(): BelongsToMany
    {
        return $this->belongsToMany(Feature::class, 'plan_version_features', 'plan_version_id', 'feature_id')
            ->withPivot('is_optional');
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
