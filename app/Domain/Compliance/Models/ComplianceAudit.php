<?php

declare(strict_types=1);

namespace App\Domain\Compliance\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/** A quality/compliance audit moving through a scheduled→conducted→scored flow. */
class ComplianceAudit extends Model
{
    use BelongsToTenant;

    public const TYPES = ['internal', 'external', 'regulatory'];

    public const OPEN_STATES = ['scheduled', 'in_progress'];

    public const TERMINAL_STATES = ['passed', 'failed'];

    public const TRANSITIONS = [
        'scheduled' => ['in_progress', 'passed', 'failed'],
        'in_progress' => ['passed', 'failed'],
        'passed' => ['in_progress'],
        'failed' => ['in_progress'],
    ];

    protected $attributes = [
        'type' => 'internal',
        'status' => 'scheduled',
    ];

    protected $fillable = [
        'tenant_id', 'reference', 'title', 'type', 'status', 'score',
        'auditor', 'scheduled_for', 'findings', 'completed_at',
    ];

    protected $casts = [
        'score' => 'integer',
        'scheduled_for' => 'date',
        'completed_at' => 'datetime',
    ];

    public function canTransitionTo(string $status): bool
    {
        return in_array($status, self::TRANSITIONS[$this->status] ?? [], true);
    }
}
