<?php

declare(strict_types=1);

namespace App\Domain\Commercial\Models;

use App\Domain\Tenancy\Models\Tenant;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Subscription extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id', 'plan_version_id', 'state',
        'trial_ends_at', 'current_period_end',
    ];

    protected $casts = [
        'trial_ends_at' => 'datetime',
        'current_period_end' => 'datetime',
    ];

    /** States in which the tenant retains full entitlement (SRS §2.1). */
    public const ACTIVE_STATES = ['trial', 'active', 'grace'];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function planVersion(): BelongsTo
    {
        return $this->belongsTo(PlanVersion::class);
    }

    public function overrides(): HasMany
    {
        return $this->hasMany(SubscriptionLimitOverride::class);
    }

    public function isEntitled(): bool
    {
        return in_array($this->state, self::ACTIVE_STATES, true);
    }
}
