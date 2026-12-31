<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Commercial\Models\Plan;
use App\Domain\Commercial\Models\Subscription;
use App\Domain\Delivery\Services\DeliveryService;
use App\Domain\Tenancy\Models\Tenant;
use Database\Seeders\CommercialCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\Concerns\ProvisionsTenants;
use Tests\TestCase;

/**
 * Phase 3 §38/§39 — delivery tracking history & token lookup, proof of delivery,
 * and cash-on-delivery reconciliation (no double collection).
 */
class DeliveryTrackingPodCodTest extends TestCase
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

    public function test_tracking_token_and_timestamped_history(): void
    {
        $tenant = $this->tenant('dt_a');

        $this->withinTenant($tenant, function () {
            $svc = app(DeliveryService::class);
            $order = $svc->createOrder(['customer_name' => 'A', 'address' => 'Z'], [['description' => 'X', 'quantity' => 1, 'unit_price_minor' => 1000]]);

            $this->assertNotEmpty($order->tracking_token);
            $svc->transition($order, 'preparing');
            $svc->assignRider($order->fresh(), $svc->registerRider(Tenant::findOrFail($order->tenant_id), ['name' => 'R']));
            $svc->transition($order->fresh(), 'out_for_delivery');
            $svc->transition($order->fresh(), 'delivered');

            $found = $svc->trackingByToken($order->tracking_token);
            $this->assertNotNull($found);
            $this->assertSame($order->id, $found->id);
            // received + preparing + out_for_delivery + delivered
            $this->assertSame(4, $found->trackingEvents()->count());
            $this->assertNull($svc->trackingByToken('nope'));
        });
    }

    public function test_proof_of_delivery_records_method(): void
    {
        $tenant = $this->tenant('dt_b');

        $this->withinTenant($tenant, function () {
            $svc = app(DeliveryService::class);
            $order = $svc->createOrder(['customer_name' => 'B', 'address' => 'Z'], [['description' => 'X', 'quantity' => 1, 'unit_price_minor' => 1000]]);

            $order = $svc->recordProofOfDelivery($order, 'otp_code', '4821');
            $this->assertSame('otp_code', $order->proof_method);
            $this->assertSame('4821', $order->proof_reference);
            $this->assertNotNull($order->proved_at);

            $this->expectException(RuntimeException::class);
            $svc->recordProofOfDelivery($order, 'telepathy');
        });
    }

    public function test_cod_reconciles_once_and_rejects_double_collection(): void
    {
        $tenant = $this->tenant('dt_c');

        $this->withinTenant($tenant, function () {
            $svc = app(DeliveryService::class);
            $order = $svc->createOrder(['customer_name' => 'C', 'address' => 'Z', 'cod' => true], [['description' => 'X', 'quantity' => 2, 'unit_price_minor' => 5000]]);

            $this->assertSame(10000, $order->cod_expected_minor); // expected = total

            $order = $svc->recordCod($order, 10000);
            $this->assertSame(10000, $order->cod_collected_minor);
            $this->assertNotNull($order->cod_reconciled_at);

            // Collecting again is rejected (no double counting).
            $this->expectException(RuntimeException::class);
            $svc->recordCod($order->fresh(), 10000);
        });
    }

    public function test_non_cod_order_cannot_record_cod(): void
    {
        $tenant = $this->tenant('dt_d');

        $this->withinTenant($tenant, function () {
            $svc = app(DeliveryService::class);
            $order = $svc->createOrder(['customer_name' => 'D', 'address' => 'Z'], [['description' => 'X', 'quantity' => 1, 'unit_price_minor' => 1000]]);

            $this->expectException(RuntimeException::class);
            $svc->recordCod($order, 1000);
        });
    }
}
