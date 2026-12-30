<?php

declare(strict_types=1);

namespace App\Domain\Concierge\Models;

use App\Domain\Hr\Models\Employee;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A guest service request handled by the concierge desk. */
class ConciergeRequest extends Model
{
    use BelongsToTenant;

    public const PRIORITIES = ['low', 'normal', 'high', 'urgent'];

    public const CATEGORIES = [
        'general', 'transport', 'dining', 'housekeeping', 'wake_up', 'amenity', 'information',
    ];

    public const OPEN_STATES = ['open', 'in_progress'];

    public const TERMINAL_STATES = ['completed', 'cancelled'];

    public const TRANSITIONS = [
        'open' => ['in_progress', 'completed', 'cancelled'],
        'in_progress' => ['completed', 'cancelled'],
        'completed' => [],
        'cancelled' => [],
    ];

    protected $attributes = [
        'category' => 'general',
        'priority' => 'normal',
        'status' => 'open',
    ];

    protected $fillable = [
        'tenant_id', 'reference', 'assigned_to', 'category', 'guest_name', 'location',
        'title', 'details', 'priority', 'status', 'logged_by', 'due_at', 'completed_at',
    ];

    protected $casts = [
        'due_at' => 'datetime',
        'completed_at' => 'datetime',
    ];

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'assigned_to');
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN_STATES, true);
    }

    public function canTransitionTo(string $status): bool
    {
        return in_array($status, self::TRANSITIONS[$this->status] ?? [], true);
    }
}
