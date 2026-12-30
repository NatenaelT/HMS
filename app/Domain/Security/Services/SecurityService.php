<?php

declare(strict_types=1);

namespace App\Domain\Security\Services;

use App\Domain\Access\Audit;
use App\Domain\Hr\Models\Employee;
use App\Domain\Security\Exceptions\SecurityException;
use App\Domain\Security\Models\SecurityIncident;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Security & incident domain service. Runs inside the active tenant context;
 * never accepts a browser-supplied tenant id. Every mutation is audited.
 */
class SecurityService
{
    /** @param array<string, mixed> $data */
    public function logIncident(array $data): SecurityIncident
    {
        $assigneeId = $this->resolveAssigneeId($data['assigned_to'] ?? null);

        $incident = SecurityIncident::create([
            'reference' => $this->nextReference(),
            'assigned_to' => $assigneeId,
            'type' => $data['type'] ?? 'general',
            'severity' => $data['severity'] ?? 'minor',
            'status' => $assigneeId !== null ? 'investigating' : 'reported',
            'location' => $data['location'] ?? null,
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'reported_by' => $data['reported_by'] ?? null,
            'authorities_notified' => (bool) ($data['authorities_notified'] ?? false),
            'occurred_at' => $data['occurred_at'] ?? now(),
        ]);

        Audit::record('security.incident.logged', $incident->tenant_id, 'security_incident', (string) $incident->id, null, [
            'reference' => $incident->reference,
            'severity' => $incident->severity,
        ]);

        return $incident;
    }

    public function assign(SecurityIncident $incident, Employee $employee): SecurityIncident
    {
        $this->guardOpen($incident);
        $incident->assigned_to = $employee->id;
        if ($incident->status === 'reported') {
            $incident->status = 'investigating';
        }
        $incident->save();

        Audit::record('security.incident.assigned', $incident->tenant_id, 'security_incident', (string) $incident->id, null, [
            'assigned_to' => $employee->id,
        ]);

        return $incident;
    }

    /** @param array<string, mixed> $meta */
    public function transition(SecurityIncident $incident, string $status, array $meta = []): SecurityIncident
    {
        if (! $incident->canTransitionTo($status)) {
            throw new SecurityException(
                "Cannot move incident {$incident->reference} from {$incident->status} to {$status}."
            );
        }

        $from = $incident->status;
        $incident->status = $status;
        if ($status === 'resolved') {
            $incident->resolved_at = now();
            if (isset($meta['action_taken'])) {
                $incident->action_taken = $meta['action_taken'];
            }
        }
        if ($status === 'investigating' && $from === 'resolved') {
            $incident->resolved_at = null;
        }
        $incident->save();

        Audit::record('security.incident.transitioned', $incident->tenant_id, 'security_incident', (string) $incident->id, null, [
            'from' => $from,
            'to' => $status,
        ]);

        return $incident;
    }

    private function guardOpen(SecurityIncident $incident): void
    {
        if (in_array($incident->status, SecurityIncident::TERMINAL_STATES, true)) {
            throw new SecurityException("Incident {$incident->reference} is {$incident->status} and cannot be changed.");
        }
    }

    private function resolveAssigneeId(mixed $assigneeId): ?int
    {
        if ($assigneeId === null) {
            return null;
        }

        return Employee::query()->whereKey($assigneeId)->value('id');
    }

    private function nextReference(): string
    {
        return DB::transaction(function () {
            $last = SecurityIncident::query()->lockForUpdate()->orderByDesc('id')->value('reference');
            $n = ($last !== null && Str::startsWith($last, 'IR-')) ? (int) Str::after($last, 'IR-') : 0;

            return 'IR-'.str_pad((string) ($n + 1), 5, '0', STR_PAD_LEFT);
        });
    }
}
