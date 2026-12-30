<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Models;

use App\Domain\Hr\Models\Employee;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A staff time-off request with a pending -> approved/rejected lifecycle. */
class LeaveRequest extends Model
{
    use BelongsToTenant;

    public const TYPES = ['vacation', 'sick', 'unpaid', 'other'];

    /** Statuses that still reserve the employee's calendar. */
    public const BLOCKING = ['pending', 'approved'];

    protected $attributes = ['type' => 'vacation', 'status' => 'pending'];

    protected $fillable = [
        'tenant_id', 'employee_id', 'type', 'starts_on', 'ends_on',
        'status', 'reason', 'decided_by',
    ];

    protected $casts = ['starts_on' => 'date', 'ends_on' => 'date'];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
