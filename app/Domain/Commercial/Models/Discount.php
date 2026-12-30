<?php

declare(strict_types=1);

namespace App\Domain\Commercial\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A platform-global discount / promotional code (spec §24). Not tenant-owned —
 * these are Betanor's commercial offers. All amounts are computed server-side.
 */
class Discount extends Model
{
    public const TYPE_PERCENTAGE = 'percentage';

    public const TYPE_FIXED = 'fixed';

    protected $fillable = [
        'code', 'name', 'type', 'value', 'min_purchase_minor', 'max_discount_minor',
        'plan_ids', 'starts_at', 'expires_at', 'max_uses', 'used_count',
        'requires_approval', 'is_active',
    ];

    protected $casts = [
        'value' => 'integer',
        'min_purchase_minor' => 'integer',
        'max_discount_minor' => 'integer',
        'plan_ids' => 'array',
        'starts_at' => 'datetime',
        'expires_at' => 'datetime',
        'max_uses' => 'integer',
        'used_count' => 'integer',
        'requires_approval' => 'boolean',
        'is_active' => 'boolean',
    ];
}
