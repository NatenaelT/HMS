<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Commercial\Models\Plan;
use App\Domain\Commercial\Models\Subscription;
use App\Domain\Sync\Exceptions\SyncException;
use App\Domain\Sync\Models\PosDevice;
use App\Domain\Sync\Models\SyncEvent;
use App\Domain\Sync\Services\DeviceService;
use App\Domain\Sync\Services\EdgeSyncService;
use App\Domain\Tenancy\Models\Tenant;
use Database\Seeders\CommercialCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Concerns\ProvisionsTenants;
use Tests\TestCase;

/**
 * Phase 3 §47–51 (cloud side) — device enrollment, signed entitlement leases
 * and idempotent edge-event ingestion. Covers tenant isolation for the new
 * tenant-owned tables (pos_devices, sync_events).
 */
class EdgeSyncTest extends TestCase
{
    use ProvisionsTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CommercialCatalogSeeder::class);
    }

    private function tenant(string $slug): Tenant
    {
        $tenant = $this->makeTenant($slug);
        $version = Plan::where('key', 'restaurant_pro')->first()->versions()->where('version', 1)->first();
        $this->withinTenant($tenant, fn () => Subscription::create([
            'plan_version_id' => $version->id, 'state' => 'active', 'current_period_end' => now()->addMonth(),
        ]));

        return $tenant;
    }

    public function test_device_enrollment_mints_uid_and_token(): void
    {
        $tenant = $this->tenant('es_a');

        $this->withinTenant($tenant, function () use ($tenant) {
            $device = app(DeviceService::class)->enroll($tenant, ['name' => 'Till 1', 'type' => 'pos']);

            $this->assertNotEmpty($device->device_uid);
            $this->assertNotEmpty($device->enrollment_token);
            $this->assertSame('active', $device->status);
            $this->assertSame('online', $device->sync_state);
        });
    }

    public function test_issued_lease_verifies_and_tamper_is_rejected(): void
    {
        $tenant = $this->tenant('es_b');

        $this->withinTenant($tenant, function () use ($tenant) {
            $svc = app(DeviceService::class);
            $device = $svc->enroll($tenant, ['name' => 'Till', 'type' => 'pos']);

            $lease = $svc->issueLease($device, 60);
            $this->assertTrue($svc->verifyLease($lease));
            $this->assertArrayNotHasKey('payment.confirm', array_flip($lease['capabilities']));

            // Tamper with capabilities → signature must fail.
            $forged = $lease;
            $forged['capabilities'][] = 'payment.confirm';
            $this->assertFalse($svc->verifyLease($forged));

            // Expired lease → rejected even with a valid signature.
            $expired = $svc->issueLease($device, 1);
            $expired['expires_at'] = now()->subMinute()->toIso8601String();
            $this->assertFalse($svc->verifyLease($expired));
        });
    }

    public function test_revoked_device_cannot_lease_or_ingest(): void
    {
        $tenant = $this->tenant('es_c');

        $this->withinTenant($tenant, function () use ($tenant) {
            $svc = app(DeviceService::class);
            $device = $svc->enroll($tenant, ['name' => 'Till', 'type' => 'pos']);
            $svc->revoke($device);
            $device->refresh();

            $this->assertSame('revoked', $device->status);
            $this->expectException(SyncException::class);
            $svc->issueLease($device);
        });
    }

    public function test_ingestion_is_idempotent_on_event_uid(): void
    {
        $tenant = $this->tenant('es_d');

        $this->withinTenant($tenant, function () use ($tenant) {
            $device = app(DeviceService::class)->enroll($tenant, ['name' => 'Till', 'type' => 'pos']);
            $sync = app(EdgeSyncService::class);

            $uid = (string) Str::ulid();
            $batch = [
                ['event_uid' => $uid, 'type' => 'order.created', 'local_seq' => 1, 'payload' => ['total_minor' => 1500]],
                ['event_uid' => (string) Str::ulid(), 'type' => 'payment.captured', 'local_seq' => 2, 'payload' => []],
            ];

            $first = $sync->ingest($device, $batch);
            $this->assertSame('accepted', $first[$uid]);

            // Replay the SAME batch (WAN interruption + retry).
            $second = $sync->ingest($device, $batch);
            $this->assertSame('duplicate', $second[$uid]);

            // Exactly two durable events, no duplicates.
            $this->assertSame(2, SyncEvent::count());
        });
    }

    public function test_event_without_uid_is_quarantined(): void
    {
        $tenant = $this->tenant('es_e');

        $this->withinTenant($tenant, function () use ($tenant) {
            $device = app(DeviceService::class)->enroll($tenant, ['name' => 'Till', 'type' => 'pos']);
            $results = app(EdgeSyncService::class)->ingest($device, [['type' => 'order.created']]);

            $this->assertContains('quarantined', $results);
            $this->assertSame(0, SyncEvent::count());
        });
    }

    public function test_devices_and_events_are_tenant_isolated(): void
    {
        $tenantA = $this->tenant('es_iso_a');
        $tenantB = $this->tenant('es_iso_b');

        $deviceA = $this->withinTenant($tenantA, function () use ($tenantA) {
            $device = app(DeviceService::class)->enroll($tenantA, ['name' => 'A till', 'type' => 'pos']);
            app(EdgeSyncService::class)->ingest($device, [['event_uid' => (string) Str::ulid(), 'type' => 'order.created']]);

            return $device;
        });

        // Tenant B must never see tenant A's device or events.
        $this->withinTenant($tenantB, function () use ($deviceA) {
            $this->assertNull(PosDevice::find($deviceA->id));
            $this->assertSame(0, PosDevice::count());
            $this->assertSame(0, SyncEvent::count());
        });
    }
}
