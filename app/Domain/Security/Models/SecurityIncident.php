<?php

declare(strict_types=1);

namespace App\Domain\Security\Models;

use App\Domain\Hr\Models\Employee;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A logged security/safety incident handled through an investigation lifecycle. */
class SecurityIncident extends Model
{
    use BelongsToTenant;

    public const SEVERITIES = ['minor', 'moderate', 'major', 'critical'];

    public const TYPES = [
        'general', 'theft', 'injury', 'fire', 'security_breach', 'property_damage', 'guest_dispute',
    ];

    public const OPEN_STATES = ['reported', 'investigating'];

    public const TERMINAL_STATES = ['closed'];

    public const TRANSITIONS = [
        'reported' => ['investigating', 'resolved'],
        'investigating' => ['resolved'],
        'resolved' => ['closed', 'investigating'],
        'closed' => [],
    ];

    protected $attributes = [
        'type' => 'general',
        'severity' => 'minor',
        'status' => 'reported',
        'authorities_notified' => false,
    ];

    protected $fillable = [
        'tenant_id', 'reference', 'assigned_to', 'type', 'severity', 'status', 'location',
        'title', 'description', 'action_taken', 'reported_by', 'authorities_notified',
        'occurred_at', 'resolved_at',
    ];

    protected $casts = [
        'authorities_notified' => 'boolean',
        'occurred_at' => 'datetime',
        'resolved_at' => 'datetime',
    ];

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'assigned_to');
    }

    public function canTransitionTo(string $status): bool
    {
        return in_array($status, self::TRANSITIONS[$this->status] ?? [], true);
    }
}
