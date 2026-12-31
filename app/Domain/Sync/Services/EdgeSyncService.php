<?php

declare(strict_types=1);

namespace App\Domain\Sync\Services;

use App\Domain\Access\Audit;
use App\Domain\Sync\Exceptions\SyncException;
use App\Domain\Sync\Models\PosDevice;
use App\Domain\Sync\Models\SyncEvent;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Cloud-side inbox for events replayed from an edge device (spec §49).
 *
 * Ingestion is idempotent on (tenant_id, event_uid): a replayed event is
 * recorded as 'duplicate' and never reprocessed, so a WAN interruption + retry
 * cannot double-apply a sale, payment or stock movement. This service records
 * and dedupes the durable event log; downstream projection of accepted events
 * into domain tables is handled by each module's own idempotent handlers.
 */
class EdgeSyncService
{
    /**
     * Ingest a batch of edge events. Returns a per-event result keyed by
     * event_uid: 'accepted', 'duplicate' or 'quarantined'.
     */
    public function ingest(PosDevice $device, array $events): array
    {
        if (! $device->isActive()) {
            throw new SyncException('Device is not active.');
        }

        $results = [];
        $accepted = 0;

        foreach ($events as $raw) {
            $uid = (string) ($raw['event_uid'] ?? '');
            $type = (string) ($raw['type'] ?? '');

            if ($uid === '' || $type === '') {
                // Cannot dedupe or route without an id and type → quarantine.
                $results[$uid === '' ? 'unidentified:'.count($results) : $uid] = 'quarantined';

                continue;
            }

            $results[$uid] = $this->ingestOne($device, $uid, $type, $raw);
            if ($results[$uid] === 'accepted') {
                $accepted++;
            }
        }

        $device->update([
            'sync_state' => 'online',
            'last_seen_at' => now(),
        ]);

        Audit::record('sync.events.ingested', $device->tenant_id, 'pos_device', (string) $device->id, null, [
            'received' => count($events), 'accepted' => $accepted,
        ]);

        return $results;
    }

    private function ingestOne(PosDevice $device, string $uid, string $type, array $raw): string
    {
        // Idempotency fast path (tenant-scoped via BelongsToTenant).
        if (SyncEvent::where('event_uid', $uid)->exists()) {
            return 'duplicate';
        }

        try {
            return DB::transaction(function () use ($device, $uid, $type, $raw) {
                SyncEvent::create([
                    'pos_device_id' => $device->id,
                    'event_uid' => $uid,
                    'local_seq' => (int) ($raw['local_seq'] ?? 0),
                    'type' => $type,
                    'payload' => $raw['payload'] ?? [],
                    'status' => 'accepted',
                    'occurred_at' => $raw['occurred_at'] ?? null,
                    'received_at' => now(),
                ]);

                return 'accepted';
            });
        } catch (QueryException $e) {
            // Lost an insert race on the unique (tenant_id, event_uid) index →
            // the event is already recorded, so this replay is a duplicate.
            if ($this->isDuplicateKey($e)) {
                return 'duplicate';
            }
            throw $e;
        }
    }

    private function isDuplicateKey(QueryException $e): bool
    {
        return (string) ($e->errorInfo[0] ?? '') === '23000'
            || str_contains(strtolower($e->getMessage()), 'duplicate');
    }
}
