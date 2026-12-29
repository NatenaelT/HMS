<?php

declare(strict_types=1);

namespace App\Domain\Pms\Services;

use App\Domain\Pms\Models\BusinessDate;
use App\Domain\Pms\Models\NightAuditRun;
use App\Domain\Pms\Models\Reservation;
use App\Domain\Tenancy\Models\Property;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Hotel night audit (PMS-10). For a property's business date it posts each
 * in-house reservation's nightly room charge + tax exactly once, records
 * exceptions, then rolls the business date forward. Idempotent: a second run for
 * the same business date posts nothing new (unique run guard + per-night
 * idempotent folio postings) — satisfies AT-04 "run audit twice, no duplicates".
 *
 * @return array{run: NightAuditRun, rolled: bool}
 */
class NightAuditService
{
    public function __construct(private readonly FolioService $folios) {}

    public function currentBusinessDate(Property $property, ?Carbon $default = null): Carbon
    {
        $row = BusinessDate::firstOrCreate(
            ['property_id' => $property->id],
            ['business_date' => ($default ?? now())->toDateString()],
        );

        return Carbon::parse($row->business_date);
    }

    public function run(Property $property, ?Carbon $businessDate = null): array
    {
        $date = $businessDate ?? $this->currentBusinessDate($property);

        $existing = NightAuditRun::query()
            ->where('property_id', $property->id)
            ->whereDate('business_date', $date->toDateString())
            ->first();

        if ($existing !== null) {
            return ['run' => $existing, 'rolled' => false]; // already audited — no duplicates
        }

        return DB::transaction(function () use ($property, $date) {
            $inHouse = Reservation::query()
                ->where('property_id', $property->id)
                ->where('status', 'checked_in')
                ->whereDate('arrival_date', '<=', $date->toDateString())
                ->whereDate('departure_date', '>', $date->toDateString())
                ->get();

            $posted = 0;
            $exceptions = [];

            foreach ($inHouse as $reservation) {
                if ((int) $reservation->rate_minor <= 0) {
                    $exceptions[] = ['reservation' => $reservation->confirmation_number, 'issue' => 'missing_rate'];

                    continue;
                }

                $folio = $this->folios->openFor($reservation);
                $key = $date->toDateString();

                $this->folios->post($folio, 'room_charge', "Room {$reservation->rate_plan_label} · {$key}", (int) $reservation->rate_minor, $date, "room:{$reservation->id}:{$key}");
                $posted++;

                $tax = Money::taxExclusive((int) $reservation->rate_minor, (int) $reservation->tax_rate_bps);
                if ($tax > 0) {
                    $this->folios->post($folio, 'tax', "Room tax · {$key}", $tax, $date, "roomtax:{$reservation->id}:{$key}");
                }
            }

            // Exceptions: expected arrivals not yet in, and overstays past departure.
            $exceptions = array_merge($exceptions, $this->arrivalExceptions($property, $date), $this->departureExceptions($property, $date));

            $run = NightAuditRun::create([
                'property_id' => $property->id,
                'business_date' => $date->toDateString(),
                'charges_posted' => $posted,
                'exceptions' => $exceptions ?: null,
                'ran_at' => now(),
            ]);

            // Roll the business date forward by one day (PMS-10).
            BusinessDate::query()->where('property_id', $property->id)
                ->update(['business_date' => $date->copy()->addDay()->toDateString()]);

            return ['run' => $run, 'rolled' => true];
        });
    }

    private function arrivalExceptions(Property $property, Carbon $date): array
    {
        return Reservation::query()
            ->where('property_id', $property->id)
            ->where('status', 'confirmed')
            ->whereDate('arrival_date', $date->toDateString())
            ->get()
            ->map(fn ($r) => ['reservation' => $r->confirmation_number, 'issue' => 'expected_arrival_not_checked_in'])
            ->all();
    }

    private function departureExceptions(Property $property, Carbon $date): array
    {
        return Reservation::query()
            ->where('property_id', $property->id)
            ->where('status', 'checked_in')
            ->whereDate('departure_date', '<=', $date->toDateString())
            ->get()
            ->map(fn ($r) => ['reservation' => $r->confirmation_number, 'issue' => 'overstay_not_checked_out'])
            ->all();
    }
}
