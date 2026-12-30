<?php

declare(strict_types=1);

namespace App\Domain\Maintenance\Models;

use App\Domain\Hr\Models\Employee;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A maintenance work order. Moves through a controlled lifecycle
 * (open → assigned → in_progress → on_hold → resolved → closed, with cancel),
 * mirroring the job-ticket flow in leading HMS maintenance modules.
 */
class WorkOrder extends Model
{
    use BelongsToTenant;

    protected $table = 'maintenance_work_orders';

    public const PRIORITIES = ['low', 'medium', 'high', 'urgent'];

    public const CATEGORIES = [
        'general', 'electrical', 'plumbing', 'hvac', 'structural',
        'equipment', 'it', 'safety', 'vehicle', 'preventive',
    ];

    /** Terminal states accept no further transition. */
    public const OPEN_STATES = ['open', 'assigned', 'in_progress', 'on_hold', 'resolved'];

    public const TERMINAL_STATES = ['closed', 'cancelled'];

    /** Allowed status transitions (from => [to, ...]). */
    public const TRANSITIONS = [
        'open' => ['assigned', 'in_progress', 'cancelled'],
        'assigned' => ['in_progress', 'on_hold', 'cancelled'],
        'in_progress' => ['on_hold', 'resolved', 'cancelled'],
        'on_hold' => ['in_progress', 'cancelled'],
        'resolved' => ['closed', 'in_progress'],
        'closed' => [],
        'cancelled' => [],
    ];

    protected $attributes = [
        'category' => 'general',
        'priority' => 'medium',
        'status' => 'open',
    ];

    protected $fillable = [
        'tenant_id', 'reference', 'asset_id', 'assigned_to', 'title', 'description',
        'category', 'priority', 'status', 'location', 'source_key', 'cost_minor',
        'reported_by', 'resolution', 'due_at', 'resolved_at', 'closed_at',
    ];

    protected $casts = [
        'cost_minor' => 'integer',
        'due_at' => 'datetime',
        'resolved_at' => 'datetime',
        'closed_at' => 'datetime',
    ];

    public function asset(): BelongsTo
    {
        return $this->belongsTo(MaintenanceAsset::class, 'asset_id');
    }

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
