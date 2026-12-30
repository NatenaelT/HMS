<?php

declare(strict_types=1);

namespace App\Domain\Commercial\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/**
 * Ledger entry marking that a renewal reminder was sent for a subscription's
 * period end at a given lead time (spec §17). Tenant-owned.
 */
class SubscriptionReminder extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id', 'subscription_id', 'days_before', 'period_end', 'sent_at',
    ];

    protected $casts = [
        'days_before' => 'integer',
        'period_end' => 'datetime',
        'sent_at' => 'datetime',
    ];
}
