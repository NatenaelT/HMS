<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Models\TenantProvisioning;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Guided, idempotent tenant provisioning (brief §12). Verifies a recorded run,
 * idempotency on resubmit (no duplicate tenant, AT-08), subdomain collision
 * handling, and cross-privilege protection (AT-22).
 */
class TenantProvisioningTest extends TestCase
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

    /** @return array<string,mixed> */
    private function payload(array $o = []): array
    {
        return array_merge([
            'idempotency_key' => 'prov-key-001',
            'name' => 'Blue Nile Resort',
            'owner_name' => 'Mimi Alemu',
            'owner_email' => 'mimi@bluenile.test',
            'default_locale' => 'en',
            'timezone' => 'Africa/Addis_Ababa',
            'currency' => 'ETB',
        ], $o);
    }

    public function test_provisioning_creates_a_completed_recorded_run(): void
    {
        $this->actingAs($this->admin())->post($this->adminBase.'/platform/provisioning', $this->payload())->assertRedirect();

        $run = TenantProvisioning::where('source_key', 'prov-key-001')->firstOrFail();
        $this->assertSame('completed', $run->state);
        $this->assertNotNull($run->tenant_id);
        $this->assertSame('ok', $run->steps['owner']);
        $this->assertDatabaseHas('tenants', ['slug' => 'blue-nile-resort']);
        $this->assertDatabaseHas('domains', ['host' => 'blue-nile-resort.betanor.et']);
    }

    public function test_resubmitting_the_same_key_does_not_duplicate_the_tenant(): void
    {
        $this->actingAs($this->admin())->post($this->adminBase.'/platform/provisioning', $this->payload())->assertRedirect();
        $countAfterFirst = Tenant::count();

        // Same idempotency key again — must be a no-op.
        $this->actingAs($this->admin())->post($this->adminBase.'/platform/provisioning', $this->payload())->assertRedirect();

        $this->assertSame($countAfterFirst, Tenant::count());
        $this->assertSame(1, TenantProvisioning::where('source_key', 'prov-key-001')->count());
    }

    public function test_subdomain_collision_is_recorded_as_retry_required_without_duplicate(): void
    {
        $this->actingAs($this->admin())->post($this->adminBase.'/platform/provisioning', $this->payload())->assertRedirect();
        $count = Tenant::count();

        // Different key, same slug → collision, must not create a second tenant.
        $this->actingAs($this->admin())->post($this->adminBase.'/platform/provisioning', $this->payload([
            'idempotency_key' => 'prov-key-002',
            'slug' => 'blue-nile-resort',
            'owner_email' => 'other@bluenile.test',
        ]))->assertRedirect();

        $this->assertSame($count, Tenant::count());
        $this->assertSame('retry_required', TenantProvisioning::where('source_key', 'prov-key-002')->firstOrFail()->state);
    }

    public function test_pages_render(): void
    {
        $this->actingAs($this->admin())->get($this->adminBase.'/platform/provisioning')->assertOk()->assertSee('Tenant provisioning');
        $this->actingAs($this->admin())->get($this->adminBase.'/platform/provisioning/create')->assertOk()->assertSee('Provision a tenant');
    }

    public function test_tenant_user_cannot_provision(): void
    {
        $this->actingAs($this->tenantOwner())->get($this->adminBase.'/platform/provisioning')->assertForbidden();
        $this->actingAs($this->tenantOwner())->post($this->adminBase.'/platform/provisioning', $this->payload(['idempotency_key' => 'x', 'name' => 'Sneaky Co']))->assertForbidden();
        $this->assertDatabaseMissing('tenants', ['slug' => 'sneaky-co']);
    }
}
