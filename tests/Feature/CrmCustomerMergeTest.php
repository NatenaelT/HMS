<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Crm\Models\Customer;
use App\Domain\Crm\Models\Feedback;
use App\Domain\Crm\Models\LoyaltyTransaction;
use App\Domain\Crm\Services\CustomerService;
use App\Domain\Crm\Services\LoyaltyService;
use App\Domain\Tenancy\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ProvisionsTenants;
use Tests\TestCase;

/**
 * CRM-01 / AT-01 — duplicate guest merge preserves loyalty and feedback by
 * re-pointing them to the survivor, and customers stay tenant-isolated.
 */
class CrmCustomerMergeTest extends TestCase
{
    use ProvisionsTenants, RefreshDatabase;

    public function test_merge_repoints_loyalty_and_feedback_to_survivor(): void
    {
        $tenant = $this->makeTenant('crm_a');

        $this->withinTenant($tenant, function () use ($tenant) {
            $primary = Customer::create(['tenant_id' => $tenant->id, 'name' => 'Abebe K.']);
            $dup = Customer::create(['tenant_id' => $tenant->id, 'name' => 'Abebe Kebede']);

            $loyalty = app(LoyaltyService::class);
            $loyalty->earn($primary, 100, 'p:1');
            $loyalty->earn($dup, 50, 'd:1');
            Feedback::create(['tenant_id' => $tenant->id, 'customer_id' => $dup->id, 'kind' => 'review', 'rating' => 5]);

            app(CustomerService::class)->merge($primary, $dup, 'same guest');

            $this->assertTrue($dup->fresh()->isMerged());
            $this->assertSame($primary->id, $dup->fresh()->merged_into_id);
            $this->assertSame(150, $loyalty->balance($primary->fresh()));
            $this->assertSame(0, LoyaltyTransaction::query()->where('customer_id', $dup->id)->count());
            $this->assertSame($primary->id, Feedback::query()->first()->customer_id);
        });
    }

    public function test_customers_are_tenant_scoped(): void
    {
        $a = $this->makeTenant('crm_scope_a');
        $b = $this->makeTenant('crm_scope_b');

        $foreignId = $this->withinTenant($a, function () use ($a) {
            return Customer::create(['tenant_id' => $a->id, 'name' => 'Foreign'])->id;
        });

        $this->withinTenant($b, function () use ($foreignId) {
            $this->assertNull(Customer::query()->find($foreignId));
            $this->assertSame(0, Customer::query()->count());
        });
    }
}
