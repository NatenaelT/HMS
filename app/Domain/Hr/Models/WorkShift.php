<?php

declare(strict_types=1);

namespace App\Domain\Hr\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class WorkShift extends Model
{
    use BelongsToTenant;

    /** Statuses that occupy the employee's calendar for overlap checks. */
    public const ACTIVE_STATES = ['scheduled', 'published', 'worked'];

    protected $attributes = ['status' => 'scheduled'];

    protected $fillable = ['tenant_id', 'employee_id', 'starts_at', 'ends_at', 'status'];

    protected $casts = ['starts_at' => 'datetime', 'ends_at' => 'datetime'];

    public function hours(): float
    {
        return $this->starts_at->floatDiffInHours($this->ends_at);
    }
}
