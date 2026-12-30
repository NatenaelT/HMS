<?php

declare(strict_types=1);

namespace App\Domain\Support\Models;

use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A customer support ticket (spec §29). Tenant-owned, fail-closed scoped. */
class SupportTicket extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id', 'reference', 'subject', 'category', 'priority', 'status',
        'description', 'requester_id', 'assignee_id', 'first_response_at',
        'sla_due_at', 'resolved_at', 'closed_at', 'satisfaction_rating', 'satisfaction_comment',
    ];

    protected $casts = [
        'first_response_at' => 'datetime',
        'sla_due_at' => 'datetime',
        'resolved_at' => 'datetime',
        'closed_at' => 'datetime',
        'satisfaction_rating' => 'integer',
    ];

    public const PRIORITIES = ['low', 'normal', 'high', 'urgent'];

    public const CATEGORIES = ['general', 'billing', 'technical', 'feature', 'other'];

    public const STATUSES = ['open', 'pending', 'resolved', 'closed'];

    public const OPEN_STATES = ['open', 'pending'];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requester_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(SupportTicketMessage::class);
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN_STATES, true);
    }

    public function slaBreached(): bool
    {
        return $this->first_response_at === null
            && $this->sla_due_at !== null
            && $this->sla_due_at->isPast();
    }
}
