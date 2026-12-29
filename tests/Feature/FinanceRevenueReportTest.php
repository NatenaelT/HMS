<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Commercial\Models\Plan;
use App\Domain\Commercial\Models\Subscription;
use App\Domain\Finance\Models\JournalEntry;
use App\Domain\Finance\Services\ReportService;
use App\Domain\Restaurant\Models\MenuCategory;
use App\Domain\Restaurant\Models\MenuItem;
use App\Domain\Restaurant\Services\OrderService;
use App\Domain\Restaurant\Services\PaymentService;
use App\Domain\Tenancy\Models\Outlet;
use App\Domain\Tenancy\Models\Tenant;
use Database\Seeders\CommercialCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\ProvisionsTenants;
use Tests\TestCase;

/**
 * AT-10 — a paid POS sale posts balanced revenue to the subledger via the
 * finance listener; the daily-revenue report reconciles to the journal and
 * never returns another tenant's rows.
 */
class FinanceRevenueReportTest extends TestCase
{
    use ProvisionsTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CommercialCatalogSeeder::class);
    }

    private function sellOne(string $slug, int $priceMinor): Tenant
    {
        $tenant = $this->makeTenant($slug);
        $version = Plan::where('key', 'hotel_pro')->first()->versions()->where('version', 1)->first(); // has pos + finance

        $this->withinTenant($tenant, function () use ($tenant, $version, $priceMinor, $slug) {
            Subscription::create(['plan_version_id' => $version->id, 'state' => 'active', 'current_period_end' => now()->addMonth()]);
            $outlet = Outlet::create(['tenant_id' => $tenant->id, 'name' => 'Bar', 'type' => 'bar']);
            $cat = MenuCategory::create(['tenant_id' => $tenant->id, 'outlet_id' => $outlet->id, 'name' => 'Drinks']);
            $item = MenuItem::create(['tenant_id' => $tenant->id, 'menu_category_id' => $cat->id, 'name' => 'Beer', 'base_price_minor' => $priceMinor]);

            $orders = app(OrderService::class);
            $payments = app(PaymentService::class);
            $order = $orders->open($tenant, $outlet->id, 'counter');
            $orders->addItem($order, $item, 1);
            $order->refresh();
            $payments->capture($order, 'cash', $order->total_minor, 'pay-'.$slug);
        });

        return $tenant;
    }

    public function test_pos_sale_posts_balanced_revenue_and_report_reconciles(): void
    {
        $tenant = $this->sellOne('finbar', 10000); // 100.00 net + 15.00 tax = 115.00

        $this->withinTenant($tenant, function () {
            $entry = JournalEntry::query()->where('source_type', 'pos_order')->firstOrFail();
            $this->assertTrue($entry->balances());

            // Cash debit 115.00; revenue credit 100.00; tax credit 15.00.
            $this->assertSame(11500, (int) $entry->lines()->sum('debit_minor'));

            $report = app(ReportService::class);
            $rows = $report->dailyRevenue(Carbon::today()->subDay(), Carbon::today()->addDay());
            $this->assertSame(10000, (int) $rows->sum('revenue_minor'));
            $this->assertSame(1500, (int) $rows->sum('tax_minor'));
            $this->assertSame(11500, $report->paymentMix(Carbon::today()->subDay(), Carbon::today()->addDay())['Cash']);
        });
    }

    public function test_report_never_returns_another_tenants_rows(): void
    {
        $a = $this->sellOne('fin_x', 10000);
        $this->sellOne('fin_y', 99900); // different revenue on tenant B

        $this->withinTenant($a, function () {
            $rows = app(ReportService::class)->dailyRevenue(Carbon::today()->subDay(), Carbon::today()->addDay());
            // Only tenant A's 100.00 revenue is visible, not B's 999.00.
            $this->assertSame(10000, (int) $rows->sum('revenue_minor'));
        });
    }
}
