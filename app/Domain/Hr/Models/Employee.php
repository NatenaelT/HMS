<?php

declare(strict_types=1);

namespace App\Domain\Hr\Models;

use App\Domain\Workforce\Models\LeaveRequest;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Employee extends Model
{
    use BelongsToTenant;

    public const BASIS_MONTHLY = 'monthly';

    public const BASIS_HOURLY = 'hourly';

    protected $attributes = [
        'employment_type' => 'full_time',
        'pay_basis' => 'monthly',
        'base_rate_minor' => 0,
        'status' => 'active',
    ];

    protected $fillable = [
        'tenant_id', 'name', 'email', 'job_title', 'employment_type',
        'pay_basis', 'base_rate_minor', 'status', 'hired_on',
    ];

    protected $casts = ['base_rate_minor' => 'integer', 'hired_on' => 'date'];

    public function shifts(): HasMany
    {
        return $this->hasMany(WorkShift::class);
    }

    public function leaveRequests(): HasMany
    {
        return $this->hasMany(LeaveRequest::class);
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }
}
