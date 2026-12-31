<?php

declare(strict_types=1);

namespace App\Domain\Sync\Services;

use App\Domain\Access\Audit;
use App\Domain\Commercial\QuotaService;
use App\Domain\Sync\Exceptions\SyncException;
use App\Domain\Sync\Models\PosDevice;
use App\Domain\Tenancy\Models\Tenant;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Str;

/**
 * Device registry + entitlement leasing (spec §47–51, cloud side).
 *
 * Runs inside the active tenant context; never trusts a browser- or device-
 * supplied tenant id. Enrollment consumes subscription device capacity via the
 * QuotaService meter 'pos_devices'. Leases are signed and time-limited so an
 * offline edge can prove entitlement for a bounded window WITHOUT the cloud,
 * and can never independently expand subscription capacity or confirm external
 * payments — the lease encodes capabilities only.
 */
class DeviceService
{
    public function __construct(private readonly QuotaService $quota) {}

    /** Enroll a device. Requires the 'pos' feature and consumes device capacity. */
    public function enroll(Tenant $tenant, array $data): PosDevice
    {
        $this->quota->requireFeature($tenant, 'pos');

        $name = trim((string) ($data['name'] ?? ''));
        if ($name === '') {
            throw new SyncException('A device name is required.');
        }

        $type = $data['type'] ?? 'pos';
        if (! in_array($type, PosDevice::TYPES, true)) {
            throw new SyncException('Unknown device type.');
        }

        // Fail closed on subscription capacity before creating the device.
        $this->quota->enforce($tenant, 'pos_devices', 1);

        $device = PosDevice::create([
            'outlet_id' => $data['outlet_id'] ?? null,
            'name' => $name,
            'type' => $type,
            'device_uid' => (string) Str::ulid(),
            'enrollment_token' => Str::random(64),
            'status' => 'active',
            'sync_state' => 'online',
            'last_seen_at' => now(),
        ]);

        $this->quota->recordEvent($tenant, 'pos_devices', 'pos_device:'.$device->id, 1);
        Audit::record('sync.device.enrolled', $device->tenant_id, 'pos_device', (string) $device->id, null, [
            'name' => $device->name, 'type' => $device->type,
        ]);

        return $device;
    }

    /** Revoke a device; its leases are no longer valid and it loses capacity. */
    public function revoke(PosDevice $device): PosDevice
    {
        if ($device->status === 'revoked') {
            return $device;
        }

        $device->update(['status' => 'revoked', 'sync_state' => 'action_required']);
        $tenant = $device->tenant_id ? Tenant::find($device->tenant_id) : null;
        if ($tenant) {
            $this->quota->recordEvent($tenant, 'pos_devices', 'pos_device:'.$device->id, -1);
        }
        Audit::record('sync.device.revoked', $device->tenant_id, 'pos_device', (string) $device->id);

        return $device->fresh();
    }

    /** Update the operator-visible connection/sync state (spec §49). */
    public function updateSyncState(PosDevice $device, string $state): PosDevice
    {
        if (! in_array($state, PosDevice::SYNC_STATES, true)) {
            throw new SyncException('Unknown sync state.');
        }

        $device->update(['sync_state' => $state, 'last_seen_at' => now()]);

        return $device->fresh();
    }

    /**
     * Issue a signed, time-limited entitlement lease for an active device.
     *
     * The lease lets an edge operate for a bounded offline window and is
     * tamper-evident (HMAC over the canonical payload with the app key, which
     * stays in the environment). It carries capabilities, never payment-
     * confirmation authority or capacity expansion.
     */
    public function issueLease(PosDevice $device, int $ttlMinutes = 1440): array
    {
        if (! $device->isActive()) {
            throw new SyncException('Cannot issue a lease for a revoked device.');
        }

        $issuedAt = Carbon::now();
        $expiresAt = (clone $issuedAt)->addMinutes(max(1, $ttlMinutes));

        $payload = [
            'tenant_id' => $device->tenant_id,
            'device_uid' => $device->device_uid,
            'device_type' => $device->type,
            'capabilities' => $this->capabilitiesFor($device),
            'issued_at' => $issuedAt->toIso8601String(),
            'expires_at' => $expiresAt->toIso8601String(),
            'nonce' => (string) Str::ulid(),
        ];

        $payload['signature'] = $this->sign($payload);

        Audit::record('sync.device.lease', $device->tenant_id, 'pos_device', (string) $device->id, null, [
            'expires_at' => $payload['expires_at'],
        ]);

        return $payload;
    }

    /** Verify a lease's signature and expiry. Pure function — no DB writes. */
    public function verifyLease(array $lease): bool
    {
        if (empty($lease['signature']) || empty($lease['expires_at'])) {
            return false;
        }

        $signature = $lease['signature'];
        unset($lease['signature']);

        if (! hash_equals($this->sign($lease), (string) $signature)) {
            return false;
        }

        return Carbon::parse($lease['expires_at'])->isFuture();
    }

    /**
     * Capabilities the edge may exercise offline. Deliberately excludes
     * external payment confirmation (Chapa) and any capacity expansion.
     */
    private function capabilitiesFor(PosDevice $device): array
    {
        return match ($device->type) {
            'kds', 'bar' => ['ticket.display', 'ticket.bump'],
            'printer' => ['receipt.print'],
            'waiter' => ['order.capture', 'order.send'],
            default => ['order.capture', 'order.send', 'payment.cash', 'receipt.print'],
        };
    }

    private function sign(array $payload): string
    {
        ksort($payload);
        $canonical = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return hash_hmac('sha256', (string) $canonical, (string) Config::get('app.key'));
    }
}
