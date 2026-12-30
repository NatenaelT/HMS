<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Access\Audit;
use App\Domain\Platform\DashboardService;
use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Platform dashboard (brief §6) and audit viewer (brief §29). Metrics come from
 * the DB (no hardcoded figures); audit log is read-only and filterable; both are
 * gated to platform staff (AT-22, AT-25).
 */
class PlatformDashboardTest extends TestCase
{
    use RefreshDatabase;

    private string $adminBase = 'http://hospitality-admin.betanor.et';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    private function admin(): User
    {
        return User::where('email', 'platform@betanor.test')->firstOrFail();
    }

    private function tenantOwner(): User
    {
        return User::where('email', 'owner@addisgrand.test')->firstOrFail();
    }

    public function test_metrics_are_computed_from_the_database(): void
    {
        $m = app(DashboardService::class)->metrics();

        $this->assertSame(Tenant::count(), $m['tenant_total']);
        $this->assertSame(50, $m['modules_total']);
        $this->assertSame($m['mrr_minor'] * 12, $m['arr_minor']);
        $this->assertGreaterThanOrEqual(0, $m['mrr_minor']);
        $this->assertArrayHasKey('subs_by_state', $m);
        $this->assertArrayHasKey('recent_activity', $m);
    }

    public function test_dashboard_renders_for_platform_admin(): void
    {
        $this->actingAs($this->admin())
            ->get($this->adminBase.'/platform')
            ->assertOk()
            ->assertSee('Platform dashboard')
            ->assertSee('Registered modules');
    }

    public function test_state_filter_narrows_the_tenant_drilldown(): void
    {
        $m = app(DashboardService::class)->metrics(['state' => 'active']);
        foreach ($m['tenant_rows'] as $row) {
            $this->assertSame('active', $row['subscription_state']);
        }
    }

    public function test_audit_viewer_lists_and_filters_events(): void
    {
        $this->actingAs($this->admin()); // so Audit::record captures an actor
        Audit::record('platform.test.ping', null, 'demo', '42', 'because');

        $this->get($this->adminBase.'/platform/audit')
            ->assertOk()
            ->assertSee('platform.test.ping');

        // Action filter matches.
        $this->get($this->adminBase.'/platform/audit?action=platform.test')
            ->assertOk()
            ->assertSee('platform.test.ping');

        // A non-matching filter hides it.
        $this->get($this->adminBase.'/platform/audit?action=nothing.here')
            ->assertOk()
            ->assertDontSee('platform.test.ping');
    }

    public function test_platform_pages_are_forbidden_to_tenant_users(): void
    {
        $this->actingAs($this->tenantOwner())->get($this->adminBase.'/platform')->assertForbidden();
        $this->actingAs($this->tenantOwner())->get($this->adminBase.'/platform/audit')->assertForbidden();
    }
}
