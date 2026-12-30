<?php

declare(strict_types=1);

namespace App\Domain\Concierge\Services;

use App\Domain\Access\Audit;
use App\Domain\Concierge\Exceptions\ConciergeException;
use App\Domain\Concierge\Models\ConciergeRequest;
use App\Domain\Hr\Models\Employee;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Concierge domain service. Runs inside the active tenant context; never accepts
 * a browser-supplied tenant id. Every mutation is audited.
 */
class ConciergeService
{
    /** @param array<string, mixed> $data */
    public function logRequest(array $data): ConciergeRequest
    {
        $assigneeId = $this->resolveAssigneeId($data['assigned_to'] ?? null);

        $request = ConciergeRequest::create([
            'reference' => $this->nextReference(),
            'assigned_to' => $assigneeId,
            'category' => $data['category'] ?? 'general',
            'guest_name' => $data['guest_name'] ?? null,
            'location' => $data['location'] ?? null,
            'title' => $data['title'],
            'details' => $data['details'] ?? null,
            'priority' => $data['priority'] ?? 'normal',
            'status' => $assigneeId !== null ? 'in_progress' : 'open',
            'logged_by' => $data['logged_by'] ?? null,
            'due_at' => $data['due_at'] ?? null,
        ]);

        Audit::record('concierge.request.logged', $request->tenant_id, 'concierge_request', (string) $request->id, null, [
            'reference' => $request->reference,
            'priority' => $request->priority,
        ]);

        return $request;
    }

    public function assign(ConciergeRequest $request, Employee $employee): ConciergeRequest
    {
        $this->guardOpen($request);
        $request->assigned_to = $employee->id;
        if ($request->status === 'open') {
            $request->status = 'in_progress';
        }
        $request->save();

        Audit::record('concierge.request.assigned', $request->tenant_id, 'concierge_request', (string) $request->id, null, [
            'assigned_to' => $employee->id,
        ]);

        return $request;
    }

    public function transition(ConciergeRequest $request, string $status): ConciergeRequest
    {
        if (! $request->canTransitionTo($status)) {
            throw new ConciergeException(
                "Cannot move request {$request->reference} from {$request->status} to {$status}."
            );
        }

        $from = $request->status;
        $request->status = $status;
        if ($status === 'completed') {
            $request->completed_at = now();
        }
        $request->save();

        Audit::record('concierge.request.transitioned', $request->tenant_id, 'concierge_request', (string) $request->id, null, [
            'from' => $from,
            'to' => $status,
        ]);

        return $request;
    }

    private function guardOpen(ConciergeRequest $request): void
    {
        if (in_array($request->status, ConciergeRequest::TERMINAL_STATES, true)) {
            throw new ConciergeException("Request {$request->reference} is {$request->status} and cannot be changed.");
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
            $last = ConciergeRequest::query()->lockForUpdate()->orderByDesc('id')->value('reference');
            $n = ($last !== null && Str::startsWith($last, 'CG-')) ? (int) Str::after($last, 'CG-') : 0;

            return 'CG-'.str_pad((string) ($n + 1), 5, '0', STR_PAD_LEFT);
        });
    }
}
