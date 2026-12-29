<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Shared deterministic money math in integer minor units (§6.5). No floats.
 */
final class Money
{
    /** Exclusive tax on a base amount, rate in basis points (1500 = 15%). Half-up. */
    public static function taxExclusive(int $baseMinor, int $rateBps): int
    {
        if ($baseMinor <= 0 || $rateBps <= 0) {
            return 0;
        }

        return intdiv($baseMinor * $rateBps + 5000, 10000);
    }
}
