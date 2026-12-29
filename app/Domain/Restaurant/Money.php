<?php

declare(strict_types=1);

namespace App\Domain\Restaurant;

/**
 * Deterministic money math in integer minor units (§6.5 — no floating point).
 * Tax is exclusive by default; rounding is half-up and reproducible.
 */
final class Money
{
    /** Exclusive tax on a base amount, given a rate in basis points (1500 = 15%). */
    public static function taxExclusive(int $baseMinor, int $rateBps): int
    {
        if ($baseMinor <= 0 || $rateBps <= 0) {
            return 0;
        }

        // round half up, integer-only: (base * rate + 5000) / 10000
        return intdiv($baseMinor * $rateBps + 5000, 10000);
    }
}
