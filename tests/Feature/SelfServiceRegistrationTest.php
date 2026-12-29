<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Domain\Access\Models\Role;
use App\Domain\Tenancy\Models\Membership;
use App\Domain\Tenancy\Models\Tenant;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Self-service business signup provisions a complete, isolated tenant and lets
 * the new owner sign in to their subdomain (PLT-01).
 */
class SelfServiceRegistrationTest extends TestCase
{
    use RefreshDatabase;

    private string $signupHost = 'http://hospitality.betanor.et';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_register_and_login_pages_render(): void
    {
        $this->get($this->signupHost.'/register')->assertOk()->assertSee('Create your workspace');
        $this->get($this->signupHost.'/login')->assertOk()->assertSee('Welcome back');
    }

    public function test_signup_provisions_a_full_tenant_and_owner(): void
    {
        $response = $this->post($this->signupHost.'/register', [
            'business_name' => 'Rift Valley Lodge',
            'owner_name' => 'Dawit Girma',
            'owner_email' => 'dawit@riftvalley.test',
            'owner_password' => 'secret-pass-1',
            'owner_password_confirmation' => 'secret-pass-1',
        ]);

        $response->assertRedirect();

        $tenant = Tenant::where('slug', 'rift-valley-lodge')->first();
        $this->assertNotNull($tenant);
        $this->assertSame('active', $tenant->status);

        $owner = User::where('email', 'dawit@riftvalley.test')->firstOrFail();
        $membership = Membership::where('user_id', $owner->id)->where('tenant_id', $tenant->id)->firstOrFail();
        $this->assertSame('active', $membership->status);
        $ownerRole = Role::where('tenant_id', $tenant->id)->where('key', 'tenant_owner')->firstOrFail();
        $this->assertTrue($membership->roleAssignments()->where('role_id', $ownerRole->id)->exists());

        $this->assertDatabaseHas('domains', ['host' => 'rift-valley-lodge.betanor.et', 'tenant_id' => $tenant->id]);

        // The owner can then sign in on their subdomain.
        $this->post('http://rift-valley-lodge.betanor.et/login', [
            'email' => 'dawit@riftvalley.test',
            'password' => 'secret-pass-1',
        ])->assertRedirect();
        $this->assertAuthenticatedAs($owner);
    }

    public function test_duplicate_email_is_rejected(): void
    {
        $this->post($this->signupHost.'/register', [
            'business_name' => 'Dup Co',
            'owner_name' => 'Owner',
            'owner_email' => 'owner@addisgrand.test', // already exists
            'owner_password' => 'secret-pass-1',
            'owner_password_confirmation' => 'secret-pass-1',
        ])->assertSessionHasErrors('owner_email');

        $this->assertDatabaseMissing('tenants', ['slug' => 'dup-co']);
    }

    public function test_password_confirmation_is_required(): void
    {
        $this->post($this->signupHost.'/register', [
            'business_name' => 'Mismatch Co',
            'owner_name' => 'Owner',
            'owner_email' => 'mismatch@test.test',
            'owner_password' => 'secret-pass-1',
            'owner_password_confirmation' => 'different-pass',
        ])->assertSessionHasErrors('owner_password');

        $this->assertDatabaseMissing('tenants', ['slug' => 'mismatch-co']);
    }
}
