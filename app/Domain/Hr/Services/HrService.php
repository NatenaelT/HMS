<?php

declare(strict_types=1);

namespace App\Domain\Hr\Services;

use App\Domain\Hr\Exceptions\HrException;
use App\Domain\Hr\Models\Employee;
use App\Domain\Hr\Models\WorkShift;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Staff directory and shift scheduling (CRM-05). An employee cannot hold two
 * overlapping active shifts (half-open interval, row-locked for concurrency).
 */
class HrService
{
    public function __construct(private readonly TenantContext $context) {}

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function hire(string $name, array $attributes = []): Employee
    {
        return Employee::create(array_merge([
            'tenant_id' => $this->context->id(),
            'name' => $name,
            'status' => 'active',
        ], $attributes));
    }

    public function scheduleShift(Employee $employee, Carbon $start, Carbon $end): WorkShift
    {
        if ($end->lte($start)) {
            throw new HrException('Shift end must be after its start.');
        }

        return DB::transaction(function () use ($employee, $start, $end) {
            Employee::query()->lockForUpdate()->findOrFail($employee->id);

            $conflict = WorkShift::query()
                ->where('employee_id', $employee->id)
                ->whereIn('status', WorkShift::ACTIVE_STATES)
                ->where('starts_at', '<', $end)
                ->where('ends_at', '>', $start)
                ->exists();

            if ($conflict) {
                throw new HrException('The employee already has a shift overlapping that time.');
            }

            return WorkShift::create([
                'tenant_id' => $employee->tenant_id,
                'employee_id' => $employee->id,
                'starts_at' => $start,
                'ends_at' => $end,
                'status' => 'scheduled',
            ]);
        });
    }

    public function publishShift(WorkShift $shift): WorkShift
    {
        $shift->update(['status' => 'published']);

        return $shift->refresh();
    }
}
