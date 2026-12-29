<?php

declare(strict_types=1);

namespace App\Domain\Messaging\Transport;

use App\Domain\Messaging\Contracts\MessageTransport;
use App\Domain\Messaging\Models\OutboxMessage;
use Illuminate\Support\Facades\Log;

/**
 * SIMULATOR — the default transport. It never contacts any real email/SMS
 * provider; it records that a send would have happened and reports success so
 * the rest of the system can be exercised locally. A real transport must be
 * bound explicitly, with verified credentials, before anything is actually sent.
 */
class SimulatedTransport implements MessageTransport
{
    public function deliver(OutboxMessage $message): bool
    {
        Log::info('[messaging-simulator] would deliver message', [
            'outbox_id' => $message->id,
            'channel' => $message->channel,
            'category' => $message->category,
            'to' => $message->to_address,
            'subject' => $message->subject,
        ]);

        return true;
    }
}
