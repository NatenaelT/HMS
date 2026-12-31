<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Commercial\Models\Plan;
use App\Domain\Commercial\Models\Subscription;
use App\Domain\Restaurant\Models\MenuCategory;
use App\Domain\Restaurant\Models\MenuItem;
use App\Domain\Restaurant\Services\OrderService;
use App\Domain\Restaurant\Services\PaymentService;
use App\Domain\Restaurant\Services\RestaurantReportService;
use App\Domain\Tenancy\Models\Outlet;
use App\Domain\Tenancy\Models\Tenant;
use Carbon\Carbon;
use Database\Seeders\CommercialCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ProvisionsTenants;
use Tests\TestCase;

/**
 * Phase 3 §52/§53 — restaurant operational reports reconcile with POS sales and
 * never include another tenant's orders.
 */
class RestaurantReportTest extends TestCase
{
    use ProvisionsTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CommercialCatalogSeeder::class);
    }

    /** @return array{0:Tenant,1:Outlet,2:MenuItem} */
    private function restaurant(string $slug, string $dish, int $price): array
    {
        $tenant = $this->makeTenant($slug);
        $version = Plan::where('key', 'restaurant_pro')->first()->versions()->where('version', 1)->first();

        return $this->withinTenant($tenant, function () use ($tenant, $version, $dish, $price) {
            Subscription::create(['plan_version_id' => $version->id, 'state' => 'active', 'current_period_end' => now()->addMonth()]);
            $outlet = Outlet::create(['tenant_id' => $tenant->id, 'name' => $tenant->slug.' Main', 'type' => 'restaurant']);
            $cat = MenuCategory::create(['tenant_id' => $tenant->id, 'outlet_id' => $outlet->id, 'name' => 'Food']);
            $item = MenuItem::create(['tenant_id' => $tenant->id, 'menu_category_id' => $cat->id, 'name' => $dish, 'base_price_minor' => $price]);

            return [$tenant, $outlet, $item];
        });
    }

    private function sell(Tenant $tenant, Outlet $outlet, MenuItem $item, int $qty, string $key): void
    {
        $orders = app(OrderService::class);
        $order = $orders->open($tenant, $outlet->id, 'dine_in');
        $orders->addItem($order, $item, $qty);
        $order->refresh();
        app(PaymentService::class)->capture($order, 'cash', $order->total_minor, $key);
    }

    public function test_sales_reports_reconcile_with_paid_orders(): void
    {
        [$tenant, $outlet, $item] = $this->restaurant('rep_a', 'Burger', 10000);

        $this->withinTenant($tenant, function () use ($tenant, $outlet, $item) {
            $this->sell($tenant, $outlet, $item, 2, 'k1');
            $this->sell($tenant, $outlet, $item, 1, 'k2');

            $from = Carbon::now()->subDay();
            $to = Carbon::now()->addDay();
            $report = app(RestaurantReportService::class);

            $summary = $report->salesSummary($from, $to);
            $this->assertSame(2, $summary['orders']);
            $this->assertSame(30000, $summary['gross_minor']); // (2+1) × 100.00

            $byProduct = $report->salesByProduct($from, $to);
            $this->assertSame('Burger', $byProduct[0]['name']);
            $this->assertSame(3, $byProduct[0]['quantity']);
            $this->assertSame(30000, $byProduct[0]['revenue_minor']);

            $this->assertSame(34500, $report->paymentMix($from, $to)['cash']); // incl. 15% tax
            $this->assertArrayHasKey('dine_in', $report->salesByChannel($from, $to));
        });
    }

    public function test_reports_are_tenant_isolated(): void
    {
        [$tenantA, $outletA, $itemA] = $this->restaurant('rep_b', 'A-dish', 10000);
        [$tenantB] = $this->restaurant('rep_c', 'B-dish', 9000);

        $this->withinTenant($tenantA, fn () => $this->sell($tenantA, $outletA, $itemA, 5, 'ka'));

        $from = Carbon::now()->subDay();
        $to = Carbon::now()->addDay();

        $this->withinTenant($tenantB, function () use ($from, $to) {
            $summary = app(RestaurantReportService::class)->salesSummary($from, $to);
            $this->assertSame(0, $summary['orders']); // tenant B sees none of A's sales
            $this->assertSame([], app(RestaurantReportService::class)->salesByProduct($from, $to));
        });
    }
}
