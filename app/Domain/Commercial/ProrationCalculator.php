<?php

declare(strict_types=1);

namespace App\Domain\Commercial;

use App\Domain\Commercial\Models\PlanVersion;
use Illuminate\Support\Carbon;

/**
 * Documented, deterministic proration for mid-period package changes (spec §19).
 *
 * Credits the unused portion of the current package and charges the target
 * package for the days remaining in the period, using nominal period lengths
 * (monthly 30 / quarterly 90 / annual 365). All integer minor-unit arithmetic;
 * the prorated charge is never negative (a credit balance is handled separately).
 */
final class ProrationCalculator
{
    public const PERIOD_DAYS = ['monthly' => 30, 'quarterly' => 90, 'annual' => 365];

    /**
     * @return array{period_days:int,remaining_days:int,credit_minor:int,charge_minor:int,proration_minor:int,currency:string}
     */
    public function compute(PlanVersion $current, PlanVersion $target, ?Carbon $periodEnd, string $cycle = 'monthly', ?Carbon $now = null): array
    {
        $now = $now ?? now();
        $periodDays = self::PERIOD_DAYS[$cycle] ?? 30;

        $remaining = $periodEnd === null ? 0 : (int) ceil($now->floatDiffInDays($periodEnd, false));
        $remaining = max(0, min($remaining, $periodDays));

        $currentPrice = $this->cyclePrice($current, $cycle);
        $targetPrice = $this->cyclePrice($target, $cycle);

        $credit = intdiv($currentPrice * $remaining, $periodDays);
        $charge = intdiv($targetPrice * $remaining, $periodDays);
        $proration = max(0, $charge - $credit);

        return [
            'period_days' => $periodDays,
            'remaining_days' => $remaining,
            'credit_minor' => $credit,
            'charge_minor' => $charge,
            'proration_minor' => $proration,
            'currency' => $target->currency,
        ];
    }

    private function cyclePrice(PlanVersion $version, string $cycle): int
    {
        return match ($cycle) {
            'quarterly' => (int) ($version->quarterly_price_minor ?: $version->price_minor),
            'annual' => (int) ($version->annual_price_minor ?: $version->price_minor),
            default => (int) $version->price_minor,
        };
    }
}
