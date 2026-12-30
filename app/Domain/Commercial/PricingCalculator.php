<?php

declare(strict_types=1);

namespace App\Domain\Commercial;

use App\Domain\Commercial\Exceptions\CheckoutException;
use App\Domain\Commercial\Models\Addon;
use App\Domain\Commercial\Models\PlanVersion;

/**
 * Server-side subscription price calculation (spec §4, §6, §9, §35).
 *
 * The browser only ever sends SELECTIONS (package version, billing cycle, add-on
 * codes + quantities). Every monetary value is resolved here from published plan
 * and add-on records in integer minor units — a customer can never set or modify
 * a price or an entitlement quantity through a request.
 */
final class PricingCalculator
{
    public const CYCLES = ['monthly', 'quarterly', 'annual'];

    /**
     * @param  array<int, array{code: string, quantity?: int}>  $addonSelections
     * @return array<string, mixed> a full, storable price breakdown
     */
    public function price(PlanVersion $version, string $cycle = 'monthly', array $addonSelections = [], bool $includeSetup = true): array
    {
        if (! in_array($cycle, self::CYCLES, true)) {
            throw new CheckoutException("Unsupported billing cycle: {$cycle}.");
        }

        if ($version->state !== 'published') {
            throw new CheckoutException('Only a published package version can be purchased.');
        }

        $packageAmount = $this->cyclePrice($version, $cycle);

        [$addonsAmount, $addonLines] = $this->addonTotal($addonSelections, $version->currency);

        $setupFee = $includeSetup ? (int) $version->setup_fee_minor : 0;
        $discount = 0; // promotions applied in a later slice (spec §24)
        $tax = 0;      // statutory tax configured in a later slice (spec §22)

        $total = $packageAmount + $addonsAmount + $setupFee - $discount + $tax;

        return [
            'currency' => $version->currency,
            'billing_cycle' => $cycle,
            'package_amount_minor' => $packageAmount,
            'addons_amount_minor' => $addonsAmount,
            'setup_fee_minor' => $setupFee,
            'discount_minor' => $discount,
            'tax_minor' => $tax,
            'total_minor' => $total,
            'lines' => array_merge(
                [['type' => 'package', 'label' => $cycle.' subscription', 'amount_minor' => $packageAmount]],
                $addonLines,
                $setupFee > 0 ? [['type' => 'setup', 'label' => 'Setup fee', 'amount_minor' => $setupFee]] : [],
            ),
        ];
    }

    /** The configured price for the chosen cycle; an unconfigured cycle is not sellable. */
    private function cyclePrice(PlanVersion $version, string $cycle): int
    {
        $amount = match ($cycle) {
            'quarterly' => (int) $version->quarterly_price_minor,
            'annual' => (int) $version->annual_price_minor,
            default => (int) $version->price_minor,
        };

        if ($amount <= 0) {
            throw new CheckoutException("The {$cycle} billing cycle is not available for this package.");
        }

        return $amount;
    }

    /**
     * @param  array<int, array{code: string, quantity?: int}>  $selections
     * @return array{0:int,1:array<int,array<string,mixed>>}
     */
    private function addonTotal(array $selections, string $currency): array
    {
        $total = 0;
        $lines = [];

        foreach ($selections as $sel) {
            $code = (string) ($sel['code'] ?? '');
            $qty = max(1, (int) ($sel['quantity'] ?? 1));

            if ($code === '') {
                continue;
            }

            $addon = Addon::where('code', $code)->where('is_active', true)->first();

            if ($addon === null) {
                throw new CheckoutException("Unknown or inactive add-on: {$code}.");
            }

            if ($addon->currency !== $currency) {
                throw new CheckoutException("Add-on {$code} currency does not match the package currency.");
            }

            $amount = (int) $addon->price_minor * $qty;
            $total += $amount;
            $lines[] = [
                'type' => 'addon',
                'code' => $addon->code,
                'label' => $addon->name,
                'quantity' => $qty,
                'unit_minor' => (int) $addon->price_minor,
                'amount_minor' => $amount,
            ];
        }

        return [$total, $lines];
    }
}
