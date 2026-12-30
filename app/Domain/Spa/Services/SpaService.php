<?php

declare(strict_types=1);

namespace App\Domain\Spa\Services;

use App\Domain\Access\Audit;
use App\Domain\Spa\Exceptions\SpaException;
use App\Domain\Spa\Models\SpaAppointment;
use App\Domain\Spa\Models\SpaService as SpaTreatment;
use Illuminate\Support\Carbon;

/**
 * Spa & wellness domain service. Runs inside the active tenant context; every
 * mutation is audited. Appointments snapshot the treatment price at booking so
 * later price changes don't rewrite history.
 */
class SpaService
{
    /** @param array<string, mixed> $data */
    public function addTreatment(array $data): SpaTreatment
    {
        $price = (int) ($data['price_minor'] ?? 0);
        $duration = (int) ($data['duration_minutes'] ?? 60);
        if ($price < 0) {
            throw new SpaException('Price cannot be negative.');
        }
        if ($duration <= 0) {
            throw new SpaException('Duration must be positive.');
        }

        $treatment = SpaTreatment::create([
            'name' => $data['name'],
            'duration_minutes' => $duration,
            'price_minor' => $price,
            'active' => (bool) ($data['active'] ?? true),
        ]);

        Audit::record('spa.treatment.added', $treatment->tenant_id, 'spa_service', (string) $treatment->id, null, [
            'name' => $treatment->name, 'price_minor' => $price,
        ]);

        return $treatment;
    }

    /** @param array<string, mixed> $data */
    public function book(SpaTreatment $treatment, array $data): SpaAppointment
    {
        if (empty($data['guest_name'])) {
            throw new SpaException('Guest name is required.');
        }

        $appointment = $treatment->appointments()->create([
            'guest_name' => $data['guest_name'],
            'therapist' => $data['therapist'] ?? null,
            'scheduled_for' => Carbon::parse($data['scheduled_for']),
            'price_minor' => $treatment->price_minor, // snapshot
            'notes' => $data['notes'] ?? null,
        ]);

        Audit::record('spa.appointment.booked', $appointment->tenant_id, 'spa_appointment', (string) $appointment->id, null, [
            'treatment' => $treatment->name, 'scheduled_for' => $appointment->scheduled_for->toDateTimeString(),
        ]);

        return $appointment;
    }

    public function transition(SpaAppointment $appointment, string $status): SpaAppointment
    {
        if (! $appointment->canTransitionTo($status)) {
            throw new SpaException("Cannot move a {$appointment->status} appointment to {$status}.");
        }
        $appointment->update(['status' => $status]);
        Audit::record('spa.appointment.'.$status, $appointment->tenant_id, 'spa_appointment', (string) $appointment->id, null, []);

        return $appointment;
    }
}
