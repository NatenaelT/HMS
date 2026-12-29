<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Commercial\Models\Plan;
use App\Domain\Commercial\Models\Subscription;
use App\Domain\Pms\Exceptions\RoomUnavailableException;
use App\Domain\Pms\Models\Room;
use App\Domain\Pms\Models\RoomType;
use App\Domain\Pms\Services\ReservationService;
use App\Domain\Restaurant\Models\MenuCategory;
use App\Domain\Restaurant\Models\MenuItem;
use App\Domain\Tenancy\Models\Outlet;
use App\Domain\Tenancy\Models\Property;
use App\Domain\Web\Services\GuestPortalService;
use App\Domain\Web\Services\PublicBookingService;
use App\Domain\Web\Services\PublicMenuService;
use Database\Seeders\CommercialCatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\ProvisionsTenants;
use Tests\TestCase;

/**
 * WEB-02 — public booking shares the front desk's inventory (no overbooking).
 * WEB-06 — a guest reaches only their own booking, via its secret token.
 * WEB-03 — the digital menu resolves only with a valid outlet QR token.
 */
class PublicPortalTest extends TestCase
{
    use ProvisionsTenants, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(CommercialCatalogSeeder::class);
    }

    private function hotel(string $slug): array
    {
        $tenant = $this->makeTenant($slug);
        $version = Plan::where('key', 'hotel_pro')->first()->versions()->where('version', 1)->first();

        return $this->withinTenant($tenant, function () use ($tenant, $version) {
            Subscription::create(['plan_version_id' => $version->id, 'state' => 'active', 'current_period_end' => now()->addMonth()]);
            $property = Property::create(['tenant_id' => $tenant->id, 'name' => 'Hotel', 'status' => 'active']);
            $type = RoomType::create(['tenant_id' => $tenant->id, 'property_id' => $property->id, 'name' => 'Standard', 'base_rate_minor' => 50000]);
            Room::create(['tenant_id' => $tenant->id, 'property_id' => $property->id, 'room_type_id' => $type->id, 'number' => '101']);

            return [$tenant, $type];
        });
    }

    public function test_public_booking_shares_inventory_with_front_desk(): void
    {
        [$tenant, $type] = $this->hotel('web_a');

        $this->withinTenant($tenant, function () use ($tenant, $type) {
            $arrival = Carbon::parse('2027-09-01');
            $departure = Carbon::parse('2027-09-03');

            $public = app(PublicBookingService::class)->book($tenant, $type, $arrival, $departure, 'Web Guest', 'guest@example.test');
            $this->assertSame('channel', $public->source);
            $this->assertNotEmpty($public->public_token);

            // The front desk now finds no room for the same dates — shared inventory.
            $this->expectException(RoomUnavailableException::class);
            app(ReservationService::class)->book($tenant, $type, $arrival->copy(), $departure->copy());
        });
    }

    public function test_guest_portal_requires_the_secret_token(): void
    {
        [$tenant, $type] = $this->hotel('web_b');

        $this->withinTenant($tenant, function () use ($tenant, $type) {
            $booking = app(PublicBookingService::class);
            $portal = app(GuestPortalService::class);

            $a = $booking->book($tenant, $type, Carbon::parse('2027-09-10'), Carbon::parse('2027-09-11'), 'Alice');
            $b = $booking->book($tenant, $type, Carbon::parse('2027-09-12'), Carbon::parse('2027-09-13'), 'Bob');

            // Correct pair resolves.
            $this->assertNotNull($portal->find($a->confirmation_number, $a->public_token));

            // Wrong token, blank token, and another booking's token are all denied.
            $this->assertNull($portal->find($a->confirmation_number, 'nope'));
            $this->assertNull($portal->find($a->confirmation_number, ''));
            $this->assertNull($portal->find($a->confirmation_number, $b->public_token));
        });
    }

    public function test_public_menu_resolves_only_with_a_valid_token(): void
    {
        $tenant = $this->makeTenant('web_c');
        $version = Plan::where('key', 'restaurant_pro')->first()->versions()->where('version', 1)->first();

        $this->withinTenant($tenant, function () use ($tenant, $version) {
            Subscription::create(['plan_version_id' => $version->id, 'state' => 'active', 'current_period_end' => now()->addMonth()]);
            $outlet = Outlet::create(['tenant_id' => $tenant->id, 'name' => 'Café', 'type' => 'cafe']);
            $cat = MenuCategory::create(['tenant_id' => $tenant->id, 'outlet_id' => $outlet->id, 'name' => 'Coffee']);
            MenuItem::create(['tenant_id' => $tenant->id, 'menu_category_id' => $cat->id, 'name' => 'Macchiato', 'base_price_minor' => 5000]);
            MenuItem::create(['tenant_id' => $tenant->id, 'menu_category_id' => $cat->id, 'name' => 'Sold out', 'base_price_minor' => 4000, 'is_available' => false]);

            $service = app(PublicMenuService::class);
            $token = $service->ensureToken($outlet);

            $resolved = $service->outletForToken($token);
            $this->assertNotNull($resolved);
            $this->assertSame($outlet->id, $resolved->id);

            $menu = $service->menu($resolved);
            $names = $menu->flatten()->pluck('name');
            $this->assertTrue($names->contains('Macchiato'));
            $this->assertFalse($names->contains('Sold out'));

            // Invalid and blank tokens resolve nothing.
            $this->assertNull($service->outletForToken('bogus-token'));
            $this->assertNull($service->outletForToken(''));
        });
    }
}
