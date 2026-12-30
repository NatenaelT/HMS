<?php

declare(strict_types=1);

namespace App\Domain\Sustainability\Services;

use App\Domain\Access\Audit;
use App\Domain\Sustainability\Models\SustainabilityReading;

/**
 * Sustainability domain service. Runs inside the active tenant context; records
 * a utility reading and audits it.
 */
class SustainabilityService
{
    /** @param array<string, mixed> $data */
    public function recordReading(array $data): SustainabilityReading
    {
        $reading = SustainabilityReading::create([
            'utility' => $data['utility'] ?? 'electricity',
            'location' => $data['location'] ?? null,
            'value_units' => (int) ($data['value_units'] ?? 0),
            'unit' => $data['unit'] ?? 'kwh',
            'period_start' => $data['period_start'],
            'period_end' => $data['period_end'],
            'recorded_by' => $data['recorded_by'] ?? null,
            'notes' => $data['notes'] ?? null,
        ]);

        Audit::record('sustainability.reading.recorded', $reading->tenant_id, 'sustainability_reading', (string) $reading->id, null, [
            'utility' => $reading->utility,
            'value_units' => $reading->value_units,
        ]);

        return $reading;
    }

    /**
     * Total consumption per utility across all recorded readings.
     *
     * @return array<string, int>
     */
    public function totalsByUtility(): array
    {
        return SustainabilityReading::query()
            ->selectRaw('utility, SUM(value_units) as total')
            ->groupBy('utility')
            ->pluck('total', 'utility')
            ->map(fn ($v) => (int) $v)
            ->all();
    }
}
