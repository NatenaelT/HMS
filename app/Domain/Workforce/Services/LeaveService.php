<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Services;

use App\Domain\Access\Audit;
use App\Domain\Hr\Models\Employee;
use App\Domain\Workforce\Exceptions\WorkforceException;
use App\Domain\Workforce\Models\LeaveRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Workforce leave domain service. Runs inside the active tenant context; every
 * mutation is audited. An employee cannot hold two date-overlapping requests
 * that are still pending or approved (checked under a row lock).
 */
class LeaveService
{
    /** @param array<string, mixed> $data */
    public function request(Employee $employee, array $data): LeaveRequest
    {
        $type = $data['type'] ?? 'vacation';
        if (! in_array($type, LeaveRequest::TYPES, true)) {
            throw new WorkforceException('Unknown leave type.');
        }

        $start = Carbon::parse($data['starts_on'])->startOfDay();
        $end = Carbon::parse($data['ends_on'])->startOfDay();
        if ($end->lessThan($start)) {
            throw new WorkforceException('End date cannot precede start date.');
        }

        return DB::transaction(function () use ($employee, $type, $start, $end, $data) {
            $overlap = LeaveRequest::query()
                ->where('employee_id', $employee->id)
                ->whereIn('status', LeaveRequest::BLOCKING)
                ->where('starts_on', '<=', $end->toDateString())
                ->where('ends_on', '>=', $start->toDateString())
                ->lockForUpdate()
                ->exists();
            if ($overlap) {
                throw new WorkforceException('The employee already has a pending or approved leave overlapping those dates.');
            }

            $leave = $employee->leaveRequests()->create([
                'type' => $type,
                'starts_on' => $start->toDateString(),
                'ends_on' => $end->toDateString(),
                'status' => 'pending',
                'reason' => $data['reason'] ?? null,
            ]);

            Audit::record('workforce.leave.requested', $leave->tenant_id, 'leave_request', (string) $leave->id, null, [
                'employee' => $employee->name, 'type' => $type,
            ]);

            return $leave;
        });
    }

    public function decide(LeaveRequest $leave, string $decision, ?string $decidedBy = null): LeaveRequest
    {
        if ($leave->status !== 'pending') {
            throw new WorkforceException('Only a pending request can be decided.');
        }
        if (! in_array($decision, ['approved', 'rejected'], true)) {
            throw new WorkforceException('Invalid decision.');
        }

        $leave->update(['status' => $decision, 'decided_by' => $decidedBy]);
        Audit::record('workforce.leave.'.$decision, $leave->tenant_id, 'leave_request', (string) $leave->id, null, []);

        return $leave;
    }

    public function cancel(LeaveRequest $leave): LeaveRequest
    {
        if (in_array($leave->status, ['rejected', 'cancelled'], true)) {
            throw new WorkforceException('Request is already closed.');
        }
        $leave->update(['status' => 'cancelled']);
        Audit::record('workforce.leave.cancelled', $leave->tenant_id, 'leave_request', (string) $leave->id, null, []);

        return $leave;
    }
}
