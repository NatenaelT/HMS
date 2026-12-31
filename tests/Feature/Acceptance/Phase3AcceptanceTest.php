<?php

declare(strict_types=1);

namespace Tests\Feature\Acceptance;

use App\Domain\Commercial\Models\Plan;
use App\Domain\Commercial\Models\Subscription;
use App\Domain\Sync\Exceptions\SyncException;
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
 * Phase 3 acceptance pack — cloud-side edge sync (SRS AT-09, AT-20).
 *
 * These exercise only the parts that can be proven in CI without physical
 * devices. The on-premise edge binary, LAN terminals, printers, cash drawers
 * and the live 24h WAN-interruption endurance run are hardware-dependent and
 * remain for real-device acceptance (see docs/phase-3-acceptance.md). Nothing
 * here should be read as certifying that hardware.
 */
class Phase3AcceptanceTest extends TestCase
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

    /**
     * AT-09 (cloud side) — an edge device queues events offline and replays
     * them after reconnecting; the cloud records exactly one posting per event
     * UUID, no matter how many times the batch is replayed.
     */
    public function test_at09_edge_replay_posts_once_per_uuid(): void
    {
        $tenant = $this->tenant('at09');

        $this->withinTenant($tenant, function () use ($tenant) {
            $device = app(DeviceService::class)->enroll($tenant, ['name' => 'LAN till', 'type' => 'pos']);
            $sync = app(EdgeSyncService::class);

            // Two provisional tickets captured while the WAN was down.
            $saleUid = (string) Str::ulid();
            $payUid = (string) Str::ulid();
            $batch = [
                ['event_uid' => $saleUid, 'type' => 'order.created', 'local_seq' => 1, 'payload' => ['total_minor' => 23000]],
                ['event_uid' => $payUid, 'type' => 'payment.captured', 'local_seq' => 2, 'payload' => ['amount_minor' => 23000, 'method' => 'cash']],
            ];

            // First flush accepts both.
            $first = $sync->ingest($device, $batch);
            $this->assertSame(['accepted', 'accepted'], [$first[$saleUid], $first[$payUid]]);

            // A flaky link replays the same batch twice more.
            $sync->ingest($device, $batch);
            $third = $sync->ingest($device, $batch);
            $this->assertSame('duplicate', $third[$saleUid]);
            $this->assertSame('duplicate', $third[$payUid]);

            // Exactly one durable posting per UUID survives.
            $this->assertSame(2, SyncEvent::count());
            $this->assertSame(1, SyncEvent::where('event_uid', $saleUid)->count());
            $this->assertSame(1, SyncEvent::where('event_uid', $payUid)->count());
        });
    }

    /**
     * AT-20 (cloud side) — an edge entitlement lease is tamper-evident and
     * time-limited, a revoked device cannot obtain one, and the lease grants
     * capabilities only: it can never elevate subscription capacity or confirm
     * external payments offline.
     */
    public function test_at20_lease_is_tamper_evident_and_cannot_elevate(): void
    {
        $tenant = $this->tenant('at20');

        $this->withinTenant($tenant, function () use ($tenant) {
            $svc = app(DeviceService::class);
            $device = $svc->enroll($tenant, ['name' => 'LAN till', 'type' => 'pos']);

            $lease = $svc->issueLease($device, 120);
            $this->assertTrue($svc->verifyLease($lease));

            // The lease confers no capacity-expansion or payment-confirmation power.
            $this->assertNotContains('capacity.expand', $lease['capabilities']);
            $this->assertNotContains('payment.confirm', $lease['capabilities']);

            // Tampering to grant such a power breaks the signature.
            $forged = $lease;
            $forged['capabilities'][] = 'capacity.expand';
            $this->assertFalse($svc->verifyLease($forged));

            // An expired lease is rejected even if otherwise well-formed.
            $expired = $svc->issueLease($device, 1);
            $expired['expires_at'] = now()->subMinute()->toIso8601String();
            $this->assertFalse($svc->verifyLease($expired));

            // A revoked device cannot obtain a fresh lease (no split-brain writer).
            $svc->revoke($device);
            try {
                $svc->issueLease($device->fresh());
                $this->fail('A revoked device must not receive a lease.');
            } catch (SyncException) {
                $this->assertTrue(true);
            }
        });
    }
}
