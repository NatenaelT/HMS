<?php

declare(strict_types=1);

namespace App\Domain\Commercial\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A package change scheduled to take effect at the end of the paid period
 * (spec §20). Tenant-owned.
 */
class ScheduledPlanChange extends Model
{
    use BelongsToTenant;

    public const STATUS_PENDING = 'pending';

    public const STATUS_APPLIED = 'applied';

    public const STATUS_CANCELED = 'canceled';

    protected $fillable = [
        'tenant_id', 'subscription_id', 'from_plan_version_id', 'to_plan_version_id',
        'direction', 'effective_at', 'status', 'reason', 'applied_at',
    ];

    protected $casts = [
        'effective_at' => 'datetime',
        'applied_at' => 'datetime',
    ];

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    public function targetVersion(): BelongsTo
    {
        return $this->belongsTo(PlanVersion::class, 'to_plan_version_id');
    }
}
