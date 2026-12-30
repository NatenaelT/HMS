<?php

declare(strict_types=1);

namespace App\Domain\FixedAssets\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/** A capital asset in the tenant's fixed-asset register. */
class FixedAsset extends Model
{
    use BelongsToTenant;

    public const CATEGORIES = ['equipment', 'furniture', 'vehicle', 'building', 'it', 'other'];

    protected $attributes = [
        'category' => 'equipment',
        'salvage_minor' => 0,
        'status' => 'active',
    ];

    protected $fillable = [
        'tenant_id', 'name', 'category', 'asset_tag', 'acquired_on', 'cost_minor',
        'salvage_minor', 'useful_life_months', 'status', 'disposed_on',
        'disposal_proceeds_minor', 'notes',
    ];

    protected $casts = [
        'acquired_on' => 'date',
        'disposed_on' => 'date',
        'cost_minor' => 'integer',
        'salvage_minor' => 'integer',
        'useful_life_months' => 'integer',
        'disposal_proceeds_minor' => 'integer',
    ];

    /** Depreciable base spread over the asset's life. */
    public function depreciableBaseMinor(): int
    {
        return max(0, $this->cost_minor - $this->salvage_minor);
    }

    /** Straight-line charge per month (integer minor units). */
    public function monthlyDepreciationMinor(): int
    {
        return $this->useful_life_months > 0
            ? intdiv($this->depreciableBaseMinor(), $this->useful_life_months)
            : 0;
    }

    /** Whole months of service from acquisition to the given date. */
    public function monthsInService(Carbon $asOf): int
    {
        if ($asOf->lessThan($this->acquired_on)) {
            return 0;
        }

        return (int) $this->acquired_on->copy()->diffInMonths($asOf);
    }

    /** Accumulated depreciation to date, capped at the depreciable base. */
    public function accumulatedDepreciationMinor(?Carbon $asOf = null): int
    {
        $asOf ??= now();
        $months = $this->monthsInService($asOf);

        if ($months >= $this->useful_life_months) {
            return $this->depreciableBaseMinor(); // fully depreciated to salvage
        }

        return min($months * $this->monthlyDepreciationMinor(), $this->depreciableBaseMinor());
    }

    /** Net book value = cost − accumulated depreciation. */
    public function netBookValueMinor(?Carbon $asOf = null): int
    {
        return $this->cost_minor - $this->accumulatedDepreciationMinor($asOf);
    }
}
