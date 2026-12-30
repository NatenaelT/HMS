<?php

declare(strict_types=1);

namespace App\Domain\Commercial\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * A monetizable add-on in the catalogue (brief §10). Platform-global; links
 * optionally to a capacity meter (top-up) or a feature flag (module unlock), and
 * may be restricted to specific packages.
 */
class Addon extends Model
{
    protected $fillable = [
        'code', 'name', 'description', 'category', 'price_minor', 'currency',
        'unit', 'default_quantity', 'billing_frequency', 'feature_key',
        'capacity_meter_key', 'is_active', 'sort_order',
    ];

    protected $casts = [
        'price_minor' => 'integer',
        'default_quantity' => 'integer',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    public const CATEGORIES = [
        'staff' => 'Additional employees',
        'rooms' => 'Additional rooms',
        'branches' => 'Additional branches',
        'pos' => 'Additional POS terminals',
        'storage' => 'Additional storage',
        'module' => 'Optional operational module',
        'analytics' => 'Advanced analytics',
        'local_server' => 'Local server installation',
        'printer' => 'Printer integration',
        'support' => 'Premium support',
        'training' => 'Training and implementation',
        'other' => 'Other',
    ];

    public const BILLING_FREQUENCIES = [
        'monthly' => 'Monthly',
        'quarterly' => 'Quarterly',
        'annual' => 'Annual',
        'one_time' => 'One-time',
    ];

    public function plans(): BelongsToMany
    {
        return $this->belongsToMany(Plan::class, 'addon_plan');
    }

    /** True when the add-on is offered for every package (no restriction set). */
    public function appliesToAllPackages(): bool
    {
        return $this->plans()->count() === 0;
    }
}
