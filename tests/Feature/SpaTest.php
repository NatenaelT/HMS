<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Commercial\Exceptions\FeatureNotEntitledException;
use App\Domain\Commercial\QuotaService;
use App\Domain\Spa\Exceptions\SpaException;
use App\Domain\Spa\Models\SpaAppointment;
use App\Domain\Spa\Services\SpaService;
use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ProvisionsTenants;
use Tests\TestCase;

/**
 * Spa & Wellness module (registry `spa_wellness`): price snapshot on booking,
 * lifecycle guard, entitlement gate and cross-tenant isolation.
 */
class SpaTest extends TestCase
{
    use ProvisionsTenants, RefreshDatabase;

    private function service(): SpaService
    {
        return app(SpaService::class);
    }

    public function test_appointment_snapshots_treatment_price(): void
    {
        $tenant = $this->makeTenant('spa_a');

        $this->withinTenant($tenant, function () {
            $svc = $this->service();
            $treatment = $svc->addTreatment(['name' => 'Deep tissue', 'duration_minutes' => 60, 'price_minor' => 120000]);

            $appt = $svc->book($treatment, ['guest_name' => 'Marta', 'scheduled_for' => '2027-02-01 10:00']);
            $this->assertSame(120000, $appt->price_minor);

            // Later price change does not alter the booked appointment.
            $treatment->update(['price_minor' => 150000]);
            $this->assertSame(120000, $appt->fresh()->price_minor);
        });
    }

    public function test_lifecycle_is_enforced(): void
    {
        $tenant = $this->makeTenant('spa_b');

        $this->withinTenant($tenant, function () {
            $svc = $this->service();
            $treatment = $svc->addTreatment(['name' => 'Facial', 'price_minor' => 80000]);
            $appt = $svc->book($treatment, ['guest_name' => 'Sol', 'scheduled_for' => '2027-02-01 11:00']);

            $svc->transition($appt, 'completed');
            $this->assertSame('completed', $appt->fresh()->status);

            $this->expectException(SpaException::class);
            $svc->transition($appt->fresh(), 'cancelled');
        });
    }

    public function test_appointments_are_invisible_across_tenants(): void
    {
        $tenantA = $this->makeTenant('spa_owner');
        $id = null;
        $this->withinTenant($tenantA, function () use (&$id) {
            $t = $this->service()->addTreatment(['name' => 'Sauna', 'price_minor' => 5000]);
            $id = $this->service()->book($t, ['guest_name' => 'Secret', 'scheduled_for' => '2027-02-01 09:00'])->id;
        });

        $tenantB = $this->makeTenant('spa_rival');
        $this->withinTenant($tenantB, function () use ($id) {
            $this->assertNull(SpaAppointment::query()->find($id));
            $this->assertSame(0, SpaAppointment::query()->count());
        });

        $this->assertNotNull(SpaAppointment::acrossTenants()->find($id));
    }

    public function test_console_entitlement_gate(): void
    {
        $this->seed(DatabaseSeeder::class);

        $owner = User::where('email', 'owner@addisgrand.test')->firstOrFail();
        $this->actingAs($owner)->get('http://addisgrand.betanor.et/spa')->assertOk()->assertSee('Spa');

        $tenant = Tenant::where('slug', 'lalibelacafe')->firstOrFail();
        $this->assertFalse(app(QuotaService::class)->isFeatureEnabled($tenant, 'spa_wellness'));
        $this->expectException(FeatureNotEntitledException::class);
        app(QuotaService::class)->requireFeature($tenant, 'spa_wellness');
    }
}
