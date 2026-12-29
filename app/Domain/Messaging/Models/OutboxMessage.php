<?php

declare(strict_types=1);

namespace App\Domain\Messaging\Models;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

class OutboxMessage extends Model
{
    use BelongsToTenant;

    protected $table = 'message_outbox';

    public const STATUS_QUEUED = 'queued';

    public const STATUS_SENT = 'sent';

    public const STATUS_SUPPRESSED = 'suppressed';

    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'tenant_id', 'customer_id', 'channel', 'category', 'to_address',
        'subject', 'body', 'status', 'reason', 'source_key', 'sent_at',
    ];

    protected $casts = ['sent_at' => 'datetime'];

    public function wasSent(): bool
    {
        return $this->status === self::STATUS_SENT;
    }

    public function wasSuppressed(): bool
    {
        return $this->status === self::STATUS_SUPPRESSED;
    }
}
