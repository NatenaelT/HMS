<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\TenantDashboardService;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ProvisionsTenants;
use Tests\TestCase;

/**
 * Tenant admin dashboard (brief §17): subscription health, headline counts,
 * capacity usage with upgrade hints, module status, onboarding progress and
 * recent activity — all tenant-scoped and resilient.
 */
class TenantDashboardTest extends TestCase
{
    use ProvisionsTenants, RefreshDatabase;

    private TenantDashboardService $dashboard;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->dashboard = app(TenantDashboardService::class);
    }

    private function cafe(): Tenant
    {
        return Tenant::where('slug', 'lalibelacafe')->firstOrFail(); // restaurant_lite
    }

    public function test_dashboard_reports_subscription_and_counts(): void
    {
        $data = $this->dashboard->forTenant($this->cafe());

        $this->assertTrue($data['subscription']['has']);
        $this->assertSame('Restaurant Lite', $data['subscription']['plan']);
        $this->assertGreaterThanOrEqual(1, $data['counts']['staff']); // owner
        $this->assertArrayHasKey('active', $data['modules']);
    }

    public function test_capacity_only_lists_constrained_meters_with_status(): void
    {
        $data = $this->dashboard->forTenant($this->cafe());

        // Restaurant Lite constrains outlets (hard 1), pos_devices (hard 2), active_staff (soft 8 / hard 10).
        $meters = collect($data['capacity'])->pluck('meter');
        $this->assertTrue($meters->contains('active_staff'));
        foreach ($data['capacity'] as $row) {
            $this->assertContains($row['status'], ['ok', 'warning', 'full']);
            $this->assertArrayHasKey('percent', $row);
        }
    }

    public function test_tenant_without_subscription_degrades_gracefully(): void
    {
        $tenant = $this->makeTenant('barenosub');
        $data = $this->dashboard->forTenant($tenant);

        $this->assertFalse($data['subscription']['has']);
        $this->assertIsArray($data['capacity']);
        $this->assertSame(0, $data['modules']['active']);
    }

    public function test_dashboard_screen_renders_for_a_member(): void
    {
        $owner = User::where('email', 'owner@lalibelacafe.test')->firstOrFail();

        $this->actingAs($owner)
            ->get('http://lalibelacafe.betanor.et/dashboard')
            ->assertOk()
            ->assertSee('Restaurant Lite');
    }

    public function test_non_member_cannot_view_dashboard(): void
    {
        $outsider = User::create(['name' => 'Outsider', 'email' => 'outsider@example.test', 'password' => bcrypt('password')]);

        $this->actingAs($outsider)
            ->get('http://lalibelacafe.betanor.et/dashboard')
            ->assertForbidden();
    }
}
