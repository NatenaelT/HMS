<?php

declare(strict_types=1);

namespace App\Domain\Support\Models;

use App\Models\User;
use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A message on a support ticket (spec §29). Internal notes are platform-only. */
class SupportTicketMessage extends Model
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id', 'support_ticket_id', 'author_id', 'author_type', 'body', 'is_internal',
    ];

    protected $casts = ['is_internal' => 'boolean'];

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(SupportTicket::class, 'support_ticket_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }
}
