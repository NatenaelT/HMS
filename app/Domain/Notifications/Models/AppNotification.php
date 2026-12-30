<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One in-app notification for one recipient (brief §28). Not tenant-scoped via
 * the global scope — it is keyed to a user and filtered by user_id — but carries
 * tenant_id for context when the notification belongs to a tenant workspace.
 */
class AppNotification extends Model
{
    protected $table = 'app_notifications';

    protected $fillable = ['user_id', 'tenant_id', 'type', 'level', 'title', 'body', 'link', 'data', 'read_at'];

    protected $casts = [
        'data' => 'array',
        'read_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isRead(): bool
    {
        return $this->read_at !== null;
    }
}
