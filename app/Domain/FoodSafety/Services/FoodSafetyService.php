<?php

declare(strict_types=1);

namespace App\Domain\FoodSafety\Services;

use App\Domain\Access\Audit;
use App\Domain\FoodSafety\Models\FoodSafetyCheck;

/**
 * Food-safety domain service. Runs inside the active tenant context; records a
 * HACCP check and audits it. A failed check is flagged for corrective action.
 */
class FoodSafetyService
{
    /** @param array<string, mixed> $data */
    public function logCheck(array $data): FoodSafetyCheck
    {
        $check = FoodSafetyCheck::create([
            'area' => $data['area'],
            'check_type' => $data['check_type'] ?? 'temperature',
            'reading_tenths' => $data['reading_tenths'] ?? null,
            'passed' => (bool) ($data['passed'] ?? true),
            'threshold_note' => $data['threshold_note'] ?? null,
            'corrective_action' => $data['corrective_action'] ?? null,
            'checked_by' => $data['checked_by'] ?? null,
            'notes' => $data['notes'] ?? null,
            'checked_at' => $data['checked_at'] ?? now(),
        ]);

        Audit::record('food_safety.check.logged', $check->tenant_id, 'food_safety_check', (string) $check->id, null, [
            'area' => $check->area,
            'passed' => $check->passed,
        ]);

        return $check;
    }
}
