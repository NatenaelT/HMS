<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Commercial\Exceptions\FeatureNotEntitledException;
use App\Domain\Commercial\QuotaService;
use App\Domain\Hr\Models\Employee;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Workforce\Exceptions\WorkforceException;
use App\Domain\Workforce\Models\LeaveRequest;
use App\Domain\Workforce\Services\LeaveService;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ProvisionsTenants;
use Tests\TestCase;

/**
 * Workforce Management module (registry `workforce_management`): leave approval
 * lifecycle, overlapping-leave guard, entitlement gate and cross-tenant
 * isolation. Builds on the existing HR employee directory.
 */
class WorkforceLeaveTest extends TestCase
{
    use ProvisionsTenants, RefreshDatabase;

    private function service(): LeaveService
    {
        return app(LeaveService::class);
    }

    private function employee(): Employee
    {
        return Employee::create(['name' => 'Selam', 'status' => 'active']);
    }

    public function test_leave_lifecycle_and_overlap_guard(): void
    {
        $tenant = $this->makeTenant('wf_a');

        $this->withinTenant($tenant, function () {
            $svc = $this->service();
            $emp = $this->employee();

            $leave = $svc->request($emp, ['type' => 'vacation', 'starts_on' => '2027-03-01', 'ends_on' => '2027-03-05']);
            $this->assertSame('pending', $leave->status);

            // Overlapping request for the same employee is rejected.
            try {
                $svc->request($emp, ['type' => 'sick', 'starts_on' => '2027-03-04', 'ends_on' => '2027-03-06']);
                $this->fail('Expected rejection of overlapping leave.');
            } catch (WorkforceException) {
            }

            $svc->decide($leave, 'approved', 'HR');
            $this->assertSame('approved', $leave->fresh()->status);

            // A decided request cannot be decided again.
            $this->expectException(WorkforceException::class);
            $svc->decide($leave->fresh(), 'rejected', 'HR');
        });
    }

    public function test_non_overlapping_leave_is_allowed_after_rejection(): void
    {
        $tenant = $this->makeTenant('wf_c');

        $this->withinTenant($tenant, function () {
            $svc = $this->service();
            $emp = $this->employee();

            $first = $svc->request($emp, ['starts_on' => '2027-03-01', 'ends_on' => '2027-03-05']);
            $svc->decide($first, 'rejected', 'HR');

            // Rejected leave no longer blocks the same dates.
            $second = $svc->request($emp, ['starts_on' => '2027-03-01', 'ends_on' => '2027-03-05']);
            $this->assertSame('pending', $second->status);
        });
    }

    public function test_leave_is_invisible_across_tenants(): void
    {
        $tenantA = $this->makeTenant('wf_owner');
        $id = null;
        $this->withinTenant($tenantA, function () use (&$id) {
            $emp = $this->employee();
            $id = $this->service()->request($emp, ['starts_on' => '2027-03-01', 'ends_on' => '2027-03-02'])->id;
        });

        $tenantB = $this->makeTenant('wf_rival');
        $this->withinTenant($tenantB, function () use ($id) {
            $this->assertNull(LeaveRequest::query()->find($id));
            $this->assertSame(0, LeaveRequest::query()->count());
        });

        $this->assertNotNull(LeaveRequest::acrossTenants()->find($id));
    }

    public function test_console_entitlement_gate(): void
    {
        $this->seed(DatabaseSeeder::class);

        $owner = User::where('email', 'owner@addisgrand.test')->firstOrFail();
        $this->actingAs($owner)->get('http://addisgrand.betanor.et/workforce')->assertOk()->assertSee('Workforce');

        $tenant = Tenant::where('slug', 'lalibelacafe')->firstOrFail();
        $this->assertFalse(app(QuotaService::class)->isFeatureEnabled($tenant, 'workforce_management'));
        $this->expectException(FeatureNotEntitledException::class);
        app(QuotaService::class)->requireFeature($tenant, 'workforce_management');
    }
}
