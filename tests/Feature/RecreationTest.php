<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Commercial\Exceptions\FeatureNotEntitledException;
use App\Domain\Commercial\QuotaService;
use App\Domain\Recreation\Exceptions\RecreationException;
use App\Domain\Recreation\Models\GymClass;
use App\Domain\Recreation\Services\RecreationService;
use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ProvisionsTenants;
use Tests\TestCase;

/**
 * Gym & Recreation module (registry `gym_recreation`): capacity guard,
 * entitlement gate and cross-tenant isolation.
 */
class RecreationTest extends TestCase
{
    use ProvisionsTenants, RefreshDatabase;

    private function service(): RecreationService
    {
        return app(RecreationService::class);
    }

    public function test_booking_cannot_exceed_class_capacity(): void
    {
        $tenant = $this->makeTenant('gym_a');

        $this->withinTenant($tenant, function () {
            $svc = $this->service();
            $class = $svc->scheduleClass(['name' => 'Spin', 'scheduled_for' => '2027-02-01 07:00', 'capacity' => 2]);

            $svc->book($class, 'A');
            $svc->book($class, 'B');
            $this->assertSame(0, $class->fresh()->seatsLeft());

            try {
                $svc->book($class, 'C');
                $this->fail('Expected rejection when class is full.');
            } catch (RecreationException) {
            }

            // Cancelling frees a seat so a new booking succeeds.
            $booking = $class->fresh()->bookings()->first();
            $svc->setBookingStatus($booking, 'cancelled');
            $this->assertSame(1, $class->fresh()->seatsLeft());
            $this->assertNotNull($svc->book($class, 'C'));
        });
    }

    public function test_classes_are_invisible_across_tenants(): void
    {
        $tenantA = $this->makeTenant('gym_owner');
        $id = null;
        $this->withinTenant($tenantA, function () use (&$id) {
            $id = $this->service()->scheduleClass(['name' => 'Secret', 'scheduled_for' => '2027-02-01 07:00', 'capacity' => 5])->id;
        });

        $tenantB = $this->makeTenant('gym_rival');
        $this->withinTenant($tenantB, function () use ($id) {
            $this->assertNull(GymClass::query()->find($id));
            $this->assertSame(0, GymClass::query()->count());
        });

        $this->assertNotNull(GymClass::acrossTenants()->find($id));
    }

    public function test_console_entitlement_gate(): void
    {
        $this->seed(DatabaseSeeder::class);

        $owner = User::where('email', 'owner@addisgrand.test')->firstOrFail();
        $this->actingAs($owner)->get('http://addisgrand.betanor.et/recreation')->assertOk()->assertSee('recreation');

        $tenant = Tenant::where('slug', 'lalibelacafe')->firstOrFail();
        $this->assertFalse(app(QuotaService::class)->isFeatureEnabled($tenant, 'gym_recreation'));
        $this->expectException(FeatureNotEntitledException::class);
        app(QuotaService::class)->requireFeature($tenant, 'gym_recreation');
    }
}
