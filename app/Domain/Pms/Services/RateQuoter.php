<?php

declare(strict_types=1);

namespace App\Domain\Pms\Services;

use App\Domain\Configuration\SettingsResolver;
use App\Domain\Pms\Models\RatePlan;
use App\Domain\Pms\Models\RoomType;
use App\Domain\Tenancy\Models\Tenant;
use Illuminate\Support\Carbon;

/**
 * Quotes the nightly rate + tax for a stay and snapshots the terms (PMS-03/04).
 * Overlapping rate plans resolve by priority (higher wins) then by the most
 * specific seasonal window; falls back to the room type's base rate.
 */
class RateQuoter
{
    public function __construct(private readonly SettingsResolver $settings) {}

    /** @return array{rate_minor:int, tax_rate_bps:int, label:string} */
    public function quote(Tenant $tenant, RoomType $roomType, Carbon $arrival): array
    {
        $plan = RatePlan::query()
            ->where('room_type_id', $roomType->id)
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('start_date')->orWhere('start_date', '<=', $arrival))
            ->where(fn ($q) => $q->whereNull('end_date')->orWhere('end_date', '>', $arrival))
            ->orderByDesc('priority')
            ->orderByRaw('start_date IS NULL') // dated (specific) windows before open-ended
            ->orderByDesc('start_date')
            ->first();

        $taxBps = (int) $this->settings->published($tenant, 'pms.room_tax_bps', 1500);

        return [
            'rate_minor' => (int) ($plan?->rate_minor ?? $roomType->base_rate_minor),
            'tax_rate_bps' => $taxBps,
            'label' => $plan?->name ?? 'Base rate',
        ];
    }
}
