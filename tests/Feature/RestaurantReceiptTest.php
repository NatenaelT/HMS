<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Commercial\Models\Plan;
use App\Domain\Commercial\Models\Subscription;
use App\Domain\Configuration\Models\SettingsVersion;
use App\Domain\Restaurant\Models\MenuCategory;
use App\Domain\Restaurant\Models\MenuItem;
use App\Domain\Restaurant\Models\Receipt;
use App\Domain\Restaurant\Services\OrderService;
use App\Domain\Restaurant\Services\PaymentService;
use App\Domain\Restaurant\Services\ReceiptService;
use App\Domain\Restaurant\Services\TableService;
use App\Domain\Tenancy\Models\Outlet;
use App\Domain\Tenancy\Models\Tenant;
use Database\Seeders\CommercialCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ProvisionsTenants;
use Tests\TestCase;

/**
 * Phase 3 §29 — receipt content, format configuration and marked reprints.
 */
class RestaurantReceiptTest extends TestCase
{
    use ProvisionsTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CommercialCatalogSeeder::class);
    }

    /** @return array{0:Tenant,1:Outlet,2:MenuItem} */
    private function restaurant(string $slug): array
    {
        $tenant = $this->makeTenant($slug);
        $version = Plan::where('key', 'restaurant_pro')->first()->versions()->where('version', 1)->first();

        return $this->withinTenant($tenant, function () use ($tenant, $version) {
            Subscription::create(['plan_version_id' => $version->id, 'state' => 'active', 'current_period_end' => now()->addMonth()]);
            $outlet = Outlet::create(['tenant_id' => $tenant->id, 'name' => $tenant->slug.' Kitchen', 'type' => 'restaurant']);
            $cat = MenuCategory::create(['tenant_id' => $tenant->id, 'outlet_id' => $outlet->id, 'name' => 'Mains']);
            $item = MenuItem::create(['tenant_id' => $tenant->id, 'menu_category_id' => $cat->id, 'name' => 'Dish', 'base_price_minor' => 10000]);

            return [$tenant, $outlet, $item];
        });
    }

    public function test_receipt_snapshot_captures_full_content(): void
    {
        [$tenant, $outlet, $item] = $this->restaurant('rcpt_a');

        $this->withinTenant($tenant, function () use ($tenant, $outlet, $item) {
            $table = app(TableService::class)->createTable($outlet->id, 'T7');
            $orders = app(OrderService::class);
            $order = $orders->open($tenant, $outlet->id, 'dine_in', $table->id);
            $orders->addItem($order, $item, 1);
            $order->refresh();

            app(PaymentService::class)->capture($order, 'cash', $order->total_minor, 'pay-rcpt-a');

            $receipt = Receipt::query()->where('order_id', $order->id)->whereNull('copy_of')->firstOrFail();
            $p = $receipt->payload;

            $this->assertSame($tenant->name, $p['business']['name']);
            $this->assertSame($outlet->name, $p['outlet']);
            $this->assertSame($order->number, $p['order_number']);
            $this->assertSame('dine_in', $p['order_type']);
            $this->assertSame('T7', $p['table']);
            $this->assertNotEmpty($p['lines']);
            $this->assertSame($receipt->number, $p['qr']);        // QR encodes the receipt number
            $this->assertSame('80mm', $p['format']['width']);     // default format
            $this->assertSame('bilingual', $p['format']['language']);
            $this->assertArrayHasKey('footer', $p);
        });
    }

    public function test_receipt_format_follows_tenant_settings(): void
    {
        [$tenant, $outlet, $item] = $this->restaurant('rcpt_b');

        $this->withinTenant($tenant, function () use ($tenant, $outlet, $item) {
            foreach (['receipt.width' => '58mm', 'receipt.language' => 'am'] as $key => $val) {
                SettingsVersion::create([
                    'tenant_id' => $tenant->id, 'key' => $key, 'version' => 1,
                    'state' => 'published', 'value' => ['value' => $val], 'published_at' => now(),
                ]);
            }

            $orders = app(OrderService::class);
            $order = $orders->open($tenant, $outlet->id, 'takeaway');
            $orders->addItem($order, $item, 1);
            $receipt = app(ReceiptService::class)->issue($order->refresh());

            $this->assertSame('58mm', $receipt->payload['format']['width']);
            $this->assertSame('am', $receipt->payload['format']['language']);
        });
    }

    public function test_reprint_is_marked_as_a_copy_and_anchors_to_original(): void
    {
        [$tenant, $outlet, $item] = $this->restaurant('rcpt_c');

        $this->withinTenant($tenant, function () use ($tenant, $outlet, $item) {
            $orders = app(OrderService::class);
            $order = $orders->open($tenant, $outlet->id, 'counter');
            $orders->addItem($order, $item, 1);
            $service = app(ReceiptService::class);
            $original = $service->issue($order->refresh());

            $copy1 = $service->reprint($original);
            $copy2 = $service->reprint($copy1); // reprinting a copy still anchors to the original

            $this->assertNull($original->copy_of);
            $this->assertSame($original->id, $copy1->copy_of);
            $this->assertSame($original->id, $copy2->copy_of);
            $this->assertStringContainsString('-C', $copy1->number);
            $this->assertStringContainsString('-C2', $copy2->number);
            $this->assertTrue($copy1->isCopy());
        });
    }
}
