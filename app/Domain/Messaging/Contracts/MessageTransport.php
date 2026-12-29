<?php

declare(strict_types=1);

namespace App\Domain\Messaging\Contracts;

use App\Domain\Messaging\Models\OutboxMessage;

/**
 * A channel that can deliver a queued outbox message. Implementations must never
 * perform real sends without explicit, verified configuration; the default bound
 * implementation is a simulator. Returns true on (simulated) delivery.
 */
interface MessageTransport
{
    public function deliver(OutboxMessage $message): bool;
}
