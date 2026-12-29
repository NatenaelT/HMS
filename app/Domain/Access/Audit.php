<?php

declare(strict_types=1);

namespace App\Domain\Access;

use App\Domain\Access\Models\AuditEvent;
use Illuminate\Support\Facades\Auth;

/**
 * Thin helper for writing append-only audit events (NFR-05).
 */
final class Audit
{
    /**
     * @param  array<string, mixed>  $changes
     */
    public static function record(
        string $action,
        ?int $tenantId = null,
        ?string $resourceType = null,
        ?string $resourceId = null,
        ?string $reason = null,
        array $changes = [],
        ?string $scope = null,
    ): AuditEvent {
        return AuditEvent::create([
            'tenant_id' => $tenantId,
            'actor_id' => Auth::id(),
            'action' => $action,
            'resource_type' => $resourceType,
            'resource_id' => $resourceId,
            'scope' => $scope,
            'reason' => $reason,
            'changes' => $changes ?: null,
            'correlation_id' => request()?->header('X-Correlation-Id'),
            'occurred_at' => now(),
        ]);
    }
}
