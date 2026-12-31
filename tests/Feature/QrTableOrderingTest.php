<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Commercial\Models\Plan;
use App\Domain\Commercial\Models\Subscription;
use App\Domain\Restaurant\Models\MenuCategory;
use App\Domain\Restaurant\Models\MenuItem;
use App\Domain\Restaurant\Services\KitchenService;
use App\Domain\Restaurant\Services\MenuService;
use App\Domain\Restaurant\Services\QrOrderService;
use App\Domain\Restaurant\Services\TableService;
use App\Domain\Tenancy\Models\Outlet;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Web\Services\PublicMenuService;
use Database\Seeders\CommercialCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\Concerns\ProvisionsTenants;
use Tests\TestCase;

/**
 * Phase 3 §31 — QR table ordering: token resolution & isolation, server-priced
 * guest submission, modifier-injection and price-manipulation prevention,
 * idempotent submissions, and waiter-approval gating before kitchen send.
 */
class QrTableOrderingTest extends TestCase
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
            $outlet = Outlet::create(['tenant_id' => $tenant->id, 'name' => $tenant->slug.' Main', 'type' => 'restaurant', 'status' => 'active']);
            $cat = MenuCategory::create(['tenant_id' => $tenant->id, 'outlet_id' => $outlet->id, 'name' => 'Food']);
            $item = MenuItem::create(['tenant_id' => $tenant->id, 'menu_category_id' => $cat->id, 'name' => 'Dish', 'base_price_minor' => 12000]);

            return [$tenant, $outlet, $item];
        });
    }

    public function test_table_resolves_by_token_and_is_tenant_isolated(): void
    {
        [$tenantA, $outletA] = $this->restaurant('qr_a');
        [$tenantB] = $this->restaurant('qr_b');

        $token = $this->withinTenant($tenantA, fn () => app(TableService::class)->createTable($outletA->id, 'T1')->qr_token);

        $this->withinTenant($tenantA, function () use ($token) {
            $this->assertNotNull(app(PublicMenuService::class)->tableForToken($token));
            $this->assertNull(app(PublicMenuService::class)->tableForToken('bogus'));
            $this->assertNull(app(PublicMenuService::class)->tableForToken(''));
        });

        // Tenant B's host must not resolve tenant A's table token.
        $this->withinTenant($tenantB, function () use ($token) {
            $this->assertNull(app(PublicMenuService::class)->tableForToken($token));
        });
    }

    public function test_guest_submission_is_server_priced_and_awaits_approval(): void
    {
        [$tenant, $outlet, $item] = $this->restaurant('qr_c');

        $this->withinTenant($tenant, function () use ($tenant, $outlet, $item) {
            $table = app(TableService::class)->createTable($outlet->id, 'T1');
            $qr = app(QrOrderService::class);

            // Client sends a bogus cheap price field — it must be ignored.
            $order = $qr->submit($tenant, $table, [
                ['menu_item_id' => $item->id, 'quantity' => 2, 'unit_price_minor' => 1],
            ], 'sub-key-1');

            $this->assertSame('qr_table', $order->type);
            $this->assertTrue($order->requires_approval);
            $this->assertSame(24000, (int) $order->lines()->sum('line_total_minor')); // 2 × 120.00, server-priced
            $this->assertSame('order_placed', $table->refresh()->status);

            // Cannot fire to the kitchen until a waiter approves.
            try {
                app(KitchenService::class)->sendToKitchen($order->refresh());
                $this->fail('Expected approval gate to block kitchen send.');
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('approval', $e->getMessage());
            }

            $qr->approve($order->refresh());
            $ticket = app(KitchenService::class)->sendToKitchen($order->refresh());
            $this->assertSame('order', $ticket->kind);
        });
    }

    public function test_duplicate_submission_key_is_idempotent(): void
    {
        [$tenant, $outlet, $item] = $this->restaurant('qr_d');

        $this->withinTenant($tenant, function () use ($tenant, $outlet, $item) {
            $table = app(TableService::class)->createTable($outlet->id, 'T1');
            $qr = app(QrOrderService::class);

            $o1 = $qr->submit($tenant, $table, [['menu_item_id' => $item->id, 'quantity' => 1]], 'dup-key');
            $o2 = $qr->submit($tenant, $table, [['menu_item_id' => $item->id, 'quantity' => 1]], 'dup-key');

            $this->assertSame($o1->id, $o2->id);
            $this->assertSame(1, $o1->refresh()->lines()->count()); // not duplicated
        });
    }

    public function test_modifier_not_offered_for_item_is_rejected(): void
    {
        [$tenant, $outlet, $item] = $this->restaurant('qr_e');

        $this->withinTenant($tenant, function () use ($tenant, $outlet, $item) {
            $menu = app(MenuService::class);
            $group = $menu->createModifierGroup('Sauces');
            $sauce = $menu->addModifier($group, 'Hot sauce', 500);
            // group NOT attached to $item.
            $table = app(TableService::class)->createTable($outlet->id, 'T1');

            $this->expectException(RuntimeException::class);
            app(QrOrderService::class)->submit($tenant, $table, [
                ['menu_item_id' => $item->id, 'quantity' => 1, 'modifier_ids' => [$sauce->id]],
            ], 'sub-mod');
        });
    }
}
