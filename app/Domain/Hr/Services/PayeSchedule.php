<?php

declare(strict_types=1);

namespace App\Domain\Hr\Services;

/**
 * Ethiopian PAYE (employment income tax) monthly schedule, using the standard
 * progressive brackets with the "quick deduction" method. All figures are in
 * minor units (santim). This is the published statutory schedule; it is a
 * starting point a tenant's accountant can adjust, not tax advice.
 *
 * Birr bands: 0–600 free; 601–1650 10% (−60); 1651–3200 15% (−142.50);
 * 3201–5250 20% (−302.50); 5251–7800 25% (−565); 7801–10900 30% (−955);
 * >10900 35% (−1500).
 */
class PayeSchedule
{
    /** @var array<int, array{upper: ?int, rate_bps: int, deduct_minor: int}> */
    private const BANDS = [
        ['upper' => 60000, 'rate_bps' => 0, 'deduct_minor' => 0],
        ['upper' => 165000, 'rate_bps' => 1000, 'deduct_minor' => 6000],
        ['upper' => 320000, 'rate_bps' => 1500, 'deduct_minor' => 14250],
        ['upper' => 525000, 'rate_bps' => 2000, 'deduct_minor' => 30250],
        ['upper' => 780000, 'rate_bps' => 2500, 'deduct_minor' => 56500],
        ['upper' => 1090000, 'rate_bps' => 3000, 'deduct_minor' => 95500],
        ['upper' => null, 'rate_bps' => 3500, 'deduct_minor' => 150000],
    ];

    public function taxFor(int $grossMinor): int
    {
        if ($grossMinor <= 0) {
            return 0;
        }

        foreach (self::BANDS as $band) {
            if ($band['upper'] === null || $grossMinor <= $band['upper']) {
                $gross = intdiv($grossMinor * $band['rate_bps'] + 5000, 10000); // half-up
                $tax = $gross - $band['deduct_minor'];

                return max(0, $tax);
            }
        }

        return 0; // unreachable (last band is open-ended)
    }
}
